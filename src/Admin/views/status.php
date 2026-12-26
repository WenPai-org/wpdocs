<?php
/**
 * Overview (档 A：概览 = 现在怎样).
 * 只读缓存快照，渲染期零同步远端 HTTP 请求；点击「重新探测」走异步 REST 探测。
 *
 * @package Wpdocs
 * @var array<string,mixed> $st
 */

use Wpdocs\Admin\Menu;
use Wpdocs\Admin\View;
use Wpdocs\Publish\Probe;
use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$probed    = ! array_key_exists( 'probed', $st ) || ! empty( $st['probed'] );
$checked   = (int) ( $st['checked_at'] ?? 0 );
$timeout   = (int) ( $st['timeout'] ?? Probe::TIMEOUT_SEC );
$home_ok   = $probed && ! empty( $st['home']['ok'] );
$site_ok   = $probed && ! empty( $st['sitemap']['ok'] );
$tree_skip = ! empty( $st['tree']['skipped'] );
$tree_ok   = $probed && ! empty( $st['tree']['ok'] );
$bind_n    = (int) \Wpdocs\Bind\Repository::count();
$redir_n   = (int) \Wpdocs\Redirect\Repository::count();
$base_show = Settings::base_url();
$content   = Settings::content_mode();

$content_lab = array(
	Settings::CONTENT_KEEP     => __( '保留正文', 'wpdocs' ),
	Settings::CONTENT_COCOBOOK => __( '文档站读取', 'wpdocs' ),
	Settings::CONTENT_GIT      => __( 'Git 写入', 'wpdocs' ),
);
$mode     = Settings::mode();
$mode_lab = array(
	Settings::MODE_OFF   => __( '关闭', 'wpdocs' ),
	Settings::MODE_PILOT => __( '指定文章', 'wpdocs' ),
	Settings::MODE_ALL   => __( '全部文章', 'wpdocs' ),
);
$mode_txt = ( $content_lab[ $content ] ?? $content );
if ( Settings::CONTENT_COCOBOOK === $content ) {
	$mode_txt .= ' · ' . ( $mode_lab[ $mode ] ?? $mode );
}

$fmt_probe = static function ( array $p ) use ( $base_show, $probed, $timeout ): string {
	if ( ! $probed || '' === $base_show ) {
		return __( '尚未探测', 'wpdocs' );
	}
	$code = (int) ( $p['code'] ?? 0 );
	$ms   = (int) ( $p['ms'] ?? 0 );
	$err  = (string) ( $p['error'] ?? '' );
	if ( '' !== $err ) {
		$clean = Probe::human_error( $err, $code, $timeout );
		return $ms > 0 ? sprintf( '%s · %dms', $clean, $ms ) : $clean;
	}
	if ( ! empty( $p['skipped'] ) ) {
		return __( '已跳过', 'wpdocs' );
	}
	if ( $code >= 400 ) {
		$clean = Probe::human_error( '', $code, $timeout );
		return $ms > 0 ? sprintf( '%s · %dms', $clean, $ms ) : $clean;
	}
	return ( 0 === $code && 0 === $ms ) ? __( '尚未探测', 'wpdocs' ) : sprintf( 'HTTP %d · %dms', $code, $ms );
};

ob_start();
?>
<form method="post" action="<?php echo esc_url( Menu::url( 'overview' ) ); ?>" class="wpdocs-inline-form" data-wpdocs-probe-form>
	<?php wp_nonce_field( 'wpdocs_probe_refresh', 'wpdocs_probe_refresh_nonce' ); ?>
	<button type="submit" class="btn btn-ghost" data-wpdocs-probe-refresh><?php esc_html_e( '重新探测', 'wpdocs' ); ?></button>
</form>
<?php
$refresh = (string) ob_get_clean();

View::page_head( __( '概览', 'wpdocs' ), __( '查看内容来源、连接状态、绑定与跳转摘要。', 'wpdocs' ), $refresh );
View::saved_notice();
View::error_notice();
if ( ! class_exists( \Wpdocs\Admin\MultisiteUI::class, false ) && is_readable( WPDOCS_DIR . 'src/Admin/MultisiteUI.php' ) ) {
	require_once WPDOCS_DIR . 'src/Admin/MultisiteUI.php';
}
\Wpdocs\Admin\MultisiteUI::render_subsite_banner();

$empty_maps   = ( 0 === $bind_n && 0 === $redir_n );
$probe_failed = ( $probed && '' !== $base_show && ! $home_ok && ! ( $site_ok || ( ! $tree_skip && $tree_ok ) ) );
$git_url      = (string) Settings::get( 'git_forgejo_url' );
$git_repos    = Settings::git_repositories();
$git_has_repo = false;
foreach ( $git_repos as $gr ) {
	if ( is_array( $gr ) && '' !== (string) ( $gr['username'] ?? '' ) && '' !== (string) ( $gr['repository'] ?? '' ) ) {
		$git_has_repo = true;
		break;
	}
}

$next_card = null;
if ( Settings::CONTENT_GIT === $content && '' === $git_url ) {
	$next_card = array( 'settings', 'accent', __( '尚未配置 Git 服务地址', 'wpdocs' ), __( '当前使用 Git 写入模式，请先前往设置填写服务地址、访问 Token 与仓库。', 'wpdocs' ), __( '去设置', 'wpdocs' ), Menu::url( 'settings' ) );
} elseif ( Settings::CONTENT_GIT === $content && ! $git_has_repo && '' === (string) Settings::get( 'git_base_directory' ) ) {
	$next_card = array( 'settings', 'accent', __( '尚未配置同步仓库', 'wpdocs' ), __( '前往设置填写仓库路径，再到「工具 → 同步」拉取文档。', 'wpdocs' ), __( '去设置', 'wpdocs' ), Menu::url( 'settings' ) );
} elseif ( Settings::CONTENT_KEEP === $content && $empty_maps ) {
	$next_card = array( 'link', 'accent', __( '尚未添加文章绑定或旧链跳转', 'wpdocs' ), __( '保留正文模式下，绑定用于一次性导入文档，跳转用于承接旧链接。', 'wpdocs' ), __( '去工具', 'wpdocs' ), Menu::url( 'tools', 'bindings' ) );
} elseif ( Settings::CONTENT_COCOBOOK === $content && '' === $base_show ) {
	$next_card = array( 'settings', 'accent', __( '尚未连接 CocoBook 文档站', 'wpdocs' ), __( '当前使用文档站读取模式，请先前往设置填写文档站地址与 Token。', 'wpdocs' ), __( '去设置', 'wpdocs' ), Menu::url( 'settings' ) );
} elseif ( Settings::CONTENT_COCOBOOK === $content && ! Settings::is_configured() ) {
	$next_card = array( 'plug', 'warn', __( '尚未填写 API Token', 'wpdocs' ), __( '搜索文档页、同步书目和接口探测需要填写 Token ID 与 Secret。', 'wpdocs' ), __( '去设置', 'wpdocs' ), Menu::url( 'settings' ) );
} elseif ( Settings::CONTENT_COCOBOOK === $content && $probe_failed ) {
	$next_card = array( 'external', 'bad', __( '暂时无法连接 CocoBook 文档站', 'wpdocs' ), __( '请核对文档站地址与网络连通性，确认后点击右上角「重新探测」。', 'wpdocs' ), __( '前往设置', 'wpdocs' ), Menu::url( 'settings' ) );
} elseif ( Settings::CONTENT_COCOBOOK === $content && $empty_maps ) {
	$next_card = array( 'link', 'accent', __( '尚未添加文章绑定或旧链跳转', 'wpdocs' ), __( '前往工具添加文章绑定，或同步书目后按标签自动对应文章。', 'wpdocs' ), __( '去工具', 'wpdocs' ), Menu::url( 'tools', 'bindings' ) );
}
if ( null !== $next_card ) {
	Wenpai_Admin_UI::next( array(
		'icon_html' => View::icon( $next_card[0] ),
		'state'     => $next_card[1],
		'title'     => $next_card[2],
		'desc'      => $next_card[3],
		'actions'   => array( array( 'label' => $next_card[4], 'variant' => 'primary', 'href' => $next_card[5] ) ),
	) );
}

if ( $probed && '' !== $base_show && ! $home_ok && ( $site_ok || ( ! $tree_skip && $tree_ok ) ) && null === $next_card ) :
	?>
	<div class="notice warn"><span><?php esc_html_e( '首页探测超时或失败，但站点地图或发布树仍可达。可点击「重新探测」复检。', 'wpdocs' ); ?></span></div>
	<?php
endif;

$drift     = \Wpdocs\Bind\DriftCheck::last();
$drift_bad = (int) ( $drift['broken'] ?? 0 ) + (int) ( $drift['stale'] ?? 0 ) + (int) ( $drift['forbidden'] ?? 0 );
if ( $drift_bad > 0 ) :
	?>
	<div class="notice warn"><span><?php
		echo esc_html( sprintf( __( '绑定抽检：%1$d 失效、%2$d 别名已变、%3$d 无权限。请到「工具 → 绑定」查看远端列。', 'wpdocs' ), (int) ( $drift['broken'] ?? 0 ), (int) ( $drift['stale'] ?? 0 ), (int) ( $drift['forbidden'] ?? 0 ) ) );
	?></span> <a href="<?php echo esc_url( Menu::url( 'tools', 'bindings' ) ); ?>"><?php esc_html_e( '打开绑定', 'wpdocs' ); ?></a></div>
	<?php
endif;

$consistency   = isset( $drift['consistency'] ) && is_array( $drift['consistency'] ) ? $drift['consistency'] : array();
$map_conflicts = (int) ( $consistency['conflict'] ?? 0 );
if ( $map_conflicts > 0 ) :
	?>
	<div class="notice warn"><span><?php
		echo esc_html( sprintf( __( '映射不一致：%d 篇文章的绑定与文档站标签指向不同页面。文档站标签优先生效，请到「工具 → 绑定」核对。', 'wpdocs' ), $map_conflicts ) );
	?></span> <a href="<?php echo esc_url( Menu::url( 'tools', 'bindings' ) ); ?>"><?php esc_html_e( '打开绑定', 'wpdocs' ); ?></a></div>
	<?php
endif;

$mx          = \Wpdocs\Metrics::snapshot( $st );
$cov         = isset( $mx['bindings'] ) && is_array( $mx['bindings'] ) ? $mx['bindings'] : array();
$ratio       = $cov['ratio'] ?? null;
$cov_detail  = sprintf( '%d / %d', (int) ( $cov['active'] ?? 0 ), (int) ( $cov['eligible'] ?? 0 ) ) . ( null !== $ratio ? ' · ' . round( (float) $ratio * 100, 1 ) . '%' : '' );
$unm         = (int) ( $mx['redirects']['unmatched'] ?? 0 );
$hist_n      = (int) ( $mx['history']['days'] ?? 0 );
$fail_r      = $mx['probe']['fail_rate_14d'] ?? null;
$samp        = (int) ( $mx['probe']['samples'] ?? 0 );
$checked_str = $checked > 0 ? wp_date( 'Y-m-d H:i', $checked ) : '';

$api              = isset( $st['api'] ) && is_array( $st['api'] ) ? $st['api'] : array( 'skipped' => true );
$show_coco_health = ( Settings::CONTENT_COCOBOOK === $content || Settings::CONTENT_KEEP === $content || '' !== $base_show );
$api_skipped      = ! $probed || empty( $api ) || ! empty( $api['skipped'] ) || empty( $api['configured'] );
$api_bad          = ! $api_skipped && empty( $api['ok'] );
$probe_bad_n      = 0;
$probe_skip_n     = 0;
if ( $probed ) {
	if ( '' !== $base_show && ! $home_ok ) { ++$probe_bad_n; }
	if ( '' !== $base_show && ! $site_ok ) { ++$probe_bad_n; }
	if ( $tree_skip ) { ++$probe_skip_n; } elseif ( '' !== $base_show && ! $tree_ok ) { ++$probe_bad_n; }
	if ( $api_skipped ) { ++$probe_skip_n; } elseif ( $api_bad ) { ++$probe_bad_n; }
}

if ( ! $probed ) {
	$probe_sum = __( '逐项探测 · 尚未执行', 'wpdocs' );
} else {
	$probe_sum = sprintf( __( '逐项探测 · %d 项', 'wpdocs' ), 4 ) . ' · ' . (
		$probe_bad_n > 0 ? sprintf( __( '%d 异常', 'wpdocs' ), $probe_bad_n )
		: ( $probe_skip_n > 0 ? sprintf( __( '%d 跳过', 'wpdocs' ), $probe_skip_n ) : __( '全部正常', 'wpdocs' ) )
	);
}

if ( $samp > 0 && null !== $fail_r ) {
	$fail_detail = sprintf( __( '%1$s%% · %2$d 日样本', 'wpdocs' ), (string) round( (float) $fail_r * 100, 1 ), $samp );
	$fail_pill   = (float) $fail_r > 0.2 ? __( '偏高', 'wpdocs' ) : __( '正常', 'wpdocs' );
	$fail_cls    = (float) $fail_r > 0.2 ? 'bad' : 'ok';
} elseif ( $probed ) {
	$fail_detail = '' !== $checked_str ? sprintf( __( '最近探测：%s（读取本地缓存快照）', 'wpdocs' ), $checked_str ) : __( '已读取缓存快照，点击右上角「重新探测」按需复检', 'wpdocs' );
	$fail_pill   = $probe_bad_n > 0 ? __( '部分异常', 'wpdocs' ) : __( '正常', 'wpdocs' );
	$fail_cls    = $probe_bad_n > 0 ? 'warn' : 'ok';
} else {
	$fail_detail = __( '打开概览不会阻塞远端请求，点击右上角「重新探测」按需检测。', 'wpdocs' );
	$fail_pill   = __( '尚未探测', 'wpdocs' );
	$fail_cls    = 'mute';
}
?>

<section class="card">
	<h2 class="section-title"><?php esc_html_e( '内容来源', 'wpdocs' ); ?></h2>
	<?php
	View::status_row( array(
		'title'      => __( '当前路径', 'wpdocs' ),
		'detail'     => $mode_txt,
		'tip'        => __( '单站仅启用一条正文来源路径，可在设置页切换保留正文、文档站读取或 Git 写入。', 'wpdocs' ),
		'icon'       => 'flash',
		'pill'       => Settings::CONTENT_KEEP === $content ? __( '本地维护', 'wpdocs' ) : __( '已启用', 'wpdocs' ),
		'pill_class' => 'ok',
		'tile_class' => 'ok',
	) );
	if ( Settings::CONTENT_GIT === $content ) {
		$git_detail = '' !== $git_url ? $git_url : __( '尚未配置 Git 服务地址', 'wpdocs' );
		if ( $git_has_repo ) {
			foreach ( $git_repos as $gr ) {
				if ( is_array( $gr ) && '' !== (string) ( $gr['username'] ?? '' ) && '' !== (string) ( $gr['repository'] ?? '' ) ) {
					$git_detail = (string) $gr['username'] . '/' . (string) $gr['repository'];
					break;
				}
			}
		}
		$git_ready = $git_has_repo || '' !== (string) Settings::get( 'git_base_directory' );
		View::status_row( array(
			'title'      => __( '仓库', 'wpdocs' ),
			'detail'     => $git_detail,
			'icon'       => 'server',
			'pill'       => $git_ready ? __( '已配置', 'wpdocs' ) : __( '未配置', 'wpdocs' ),
			'pill_class' => $git_ready ? 'ok' : 'mute',
			'tile_class' => $git_ready ? 'ok' : '',
		) );
	} elseif ( '' !== $base_show || Settings::CONTENT_COCOBOOK === $content ) {
		$cb_pill = '' === $base_show ? __( '未配置', 'wpdocs' ) : ( ! $probed ? __( '待探测', 'wpdocs' ) : ( $home_ok ? __( '已连接', 'wpdocs' ) : __( '连接异常', 'wpdocs' ) ) );
		$cb_cls  = '' === $base_show || ! $probed ? 'mute' : ( $home_ok ? 'ok' : 'bad' );
		View::status_row( array(
			'title'      => __( 'CocoBook 文档站', 'wpdocs' ),
			'detail'     => '' !== $base_show ? $base_show : __( '尚未填写地址', 'wpdocs' ),
			'url'        => '' !== $base_show,
			'icon'       => 'external',
			'pill'       => $cb_pill,
			'pill_class' => $cb_cls,
			'tile_class' => 'mute' === $cb_cls ? '' : $cb_cls,
			'attrs'      => array( 'data-wpdocs-probe-row' => 'cocobook' ),
		) );
	}
	View::status_row( array(
		'title'      => __( '文章绑定', 'wpdocs' ),
		'detail'     => $cov_detail,
		'icon'       => 'link',
		'pill'       => $bind_n > 0 ? __( '已配置', 'wpdocs' ) : __( '未绑定', 'wpdocs' ),
		'pill_class' => $bind_n > 0 ? 'ok' : 'mute',
		'tile_class' => $bind_n > 0 ? 'ok' : '',
	) );
	View::status_row( array(
		'title'      => __( '旧链跳转', 'wpdocs' ),
		'detail'     => $hist_n > 0 ? sprintf( __( '%1$d 条 · 未匹配 %2$d', 'wpdocs' ), $redir_n, $unm ) : sprintf( __( '%d 条映射', 'wpdocs' ), $redir_n ),
		'icon'       => 'share',
		'pill'       => $redir_n > 0 ? ( $unm > 0 ? __( '待补齐', 'wpdocs' ) : __( '已配置', 'wpdocs' ) ) : __( '未配置', 'wpdocs' ),
		'pill_class' => $redir_n > 0 ? ( $unm > 0 ? 'warn' : 'ok' ) : 'mute',
		'tile_class' => $redir_n > 0 ? ( $unm > 0 ? 'warn' : 'ok' ) : '',
	) );
	Wenpai_Admin_UI::card_foot( array(
		'start'   => true,
		'meta'    => __( '配置内容来源请前往设置，管理绑定、跳转与同步请前往工具。', 'wpdocs' ),
		'actions' => array(
			array( 'label' => __( '打开设置', 'wpdocs' ), 'href' => Menu::url( 'settings' ), 'variant' => 'ghost' ),
			array( 'label' => __( '打开工具', 'wpdocs' ), 'href' => Menu::url( 'tools' ), 'variant' => 'ghost' ),
		),
	) );
	?>
</section>

<?php if ( $show_coco_health ) : ?>
<section class="card wpdocs-status-stack" id="wpdocs-probe-card">
	<h2 class="section-title"><?php esc_html_e( '探测与健康', 'wpdocs' ); ?></h2>
	<?php
	View::status_row( array(
		'title'      => __( '连通性快照', 'wpdocs' ),
		'detail'     => $fail_detail,
		'tip'        => __( '仅对文档站首页、站点地图与发布树发起只读 HEAD 探测，不写入任何远端内容。', 'wpdocs' ),
		'icon'       => 'server',
		'pill'       => $fail_pill,
		'pill_class' => $fail_cls,
		'tile_class' => 'mute' === $fail_cls ? '' : $fail_cls,
		'attrs'      => array( 'data-wpdocs-probe-row' => 'summary' ),
	) );
	?>
	<details<?php echo ( $probed && $probe_bad_n > 0 ) ? ' open' : ''; ?> data-wpdocs-probe-details>
		<summary data-wpdocs-probe-summary><?php echo esc_html( $probe_sum ); ?></summary>
	<?php
	View::status_row( array(
		'title'      => __( '首页', 'wpdocs' ),
		'detail'     => $fmt_probe( (array) ( $st['home'] ?? array() ) ),
		'icon'       => 'home',
		'pill'       => ! $probed || '' === $base_show ? __( '尚未探测', 'wpdocs' ) : ( $home_ok ? __( '正常', 'wpdocs' ) : __( '连接异常', 'wpdocs' ) ),
		'pill_class' => ! $probed || '' === $base_show ? 'mute' : ( $home_ok ? 'ok' : 'bad' ),
		'tile_class' => ! $probed || '' === $base_show ? '' : ( $home_ok ? 'ok' : 'bad' ),
		'attrs'      => array( 'data-wpdocs-probe-row' => 'home' ),
	) );
	View::status_row( array(
		'title'      => __( '站点地图', 'wpdocs' ),
		'detail'     => $fmt_probe( (array) ( $st['sitemap'] ?? array() ) ),
		'icon'       => 'map',
		'pill'       => ! $probed || '' === $base_show ? __( '尚未探测', 'wpdocs' ) : ( $site_ok ? __( '正常', 'wpdocs' ) : __( '连接异常', 'wpdocs' ) ),
		'pill_class' => ! $probed || '' === $base_show ? 'mute' : ( $site_ok ? 'ok' : 'warn' ),
		'tile_class' => ! $probed || '' === $base_show ? '' : ( $site_ok ? 'ok' : 'warn' ),
		'attrs'      => array( 'data-wpdocs-probe-row' => 'sitemap' ),
	) );
	View::status_row( array(
		'title'      => __( '发布树', 'wpdocs' ),
		'detail'     => ! $probed ? __( '尚未探测', 'wpdocs' ) : ( $tree_skip ? __( '已跳过', 'wpdocs' ) : $fmt_probe( (array) ( $st['tree'] ?? array() ) ) ),
		'icon'       => 'server',
		'pill'       => ! $probed ? __( '尚未探测', 'wpdocs' ) : ( $tree_skip ? __( '已跳过', 'wpdocs' ) : ( $tree_ok ? __( '正常', 'wpdocs' ) : __( '连接异常', 'wpdocs' ) ) ),
		'pill_class' => ! $probed || $tree_skip ? 'mute' : ( $tree_ok ? 'ok' : 'bad' ),
		'tile_class' => ! $probed || $tree_skip ? '' : ( $tree_ok ? 'ok' : 'bad' ),
		'attrs'      => array( 'data-wpdocs-probe-row' => 'tree' ),
	) );
	if ( ! $probed || $api_skipped ) {
		$api_detail = ! $probed && Settings::is_configured() ? __( '尚未探测', 'wpdocs' ) : __( '未配置 Token，搜索与同步不可用', 'wpdocs' );
		$api_pill   = ! $probed ? ( Settings::is_configured() ? __( '尚未探测', 'wpdocs' ) : __( '未配置', 'wpdocs' ) ) : __( '已跳过', 'wpdocs' );
		View::status_row( array(
			'title'      => __( '接口', 'wpdocs' ),
			'detail'     => $api_detail,
			'icon'       => 'plug',
			'pill'       => $api_pill,
			'pill_class' => 'mute',
			'tile_class' => '',
			'attrs'      => array( 'data-wpdocs-probe-row' => 'api' ),
		) );
	} else {
		$api_ok  = ! empty( $api['ok'] );
		$api_ver = (string) ( $api['version'] ?? '' );
		$api_ms  = (int) ( $api['ms'] ?? 0 );
		$detail  = $api_ok
			? ( '' !== $api_ver ? sprintf( '%s · %dms', $api_ver, $api_ms ) : sprintf( '%dms', $api_ms ) )
			: sprintf( '%s · %dms', Probe::human_error( (string) ( $api['error'] ?? '' ), (int) ( $api['code'] ?? 0 ), $timeout ), $api_ms );
		View::status_row( array(
			'title'      => __( '接口', 'wpdocs' ),
			'detail'     => $detail,
			'icon'       => 'plug',
			'pill'       => $api_ok ? __( '已连接', 'wpdocs' ) : __( '连接异常', 'wpdocs' ),
			'pill_class' => $api_ok ? 'ok' : 'bad',
			'tile_class' => $api_ok ? 'ok' : 'bad',
			'attrs'      => array( 'data-wpdocs-probe-row' => 'api' ),
		) );
	}
	?>
	</details>
</section>
<?php endif; ?>

<?php
$wpdocs_display = class_exists( \Wpdocs\Integration\Suite::class ) ? \Wpdocs\Integration\Suite::display() : array();
$wpdocs_wl      = ! empty( $wpdocs_display['whitelabel'] );
$wpdocs_wpcy_on = class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
	&& Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' );
$wpdocs_mind_on = class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
	&& Wenpai_Admin_UI::is_required_plugin_active( 'wpmind' );
$wpdocs_ai_on   = Settings::wpmind_ai_docs_enabled();
?>
<section class="card wpdocs-status-stack" id="wpdocs-ecosystem-linkage">
	<h2 class="section-title"><?php echo esc_html( $wpdocs_wl ? __( '运行联动', 'wpdocs' ) : __( '生态联动', 'wpdocs' ) ); ?></h2>
	<?php
	Wenpai_Admin_UI::unlock_gate( array(
		'requires_plugin'     => 'wp-china-yes',
		'active'              => $wpdocs_wpcy_on,
		'whitelabel'          => $wpdocs_wl,
		'feature_title'       => $wpdocs_wl ? __( '品牌白标与套件线路', 'wpdocs' ) : __( '文派叶子 · 白标与套件线路', 'wpdocs' ),
		'feature_desc'        => $wpdocs_wpcy_on
			? ( Settings::suite_whitelabel_sync_enabled() ? __( '已启用全套白标外链隐藏与套件加速线路继承。', 'wpdocs' ) : __( '已联动套件中枢，可在设置页按需开启白标与加速线路继承。', 'wpdocs' ) )
			: ( $wpdocs_wl ? __( '核心正文管理、文档站读取与旧链跳转保持独立可用。', 'wpdocs' ) : __( '启用文派叶子后解锁文档站全套白标隐藏与套件加速线路继承。', 'wpdocs' ) ),
		'active_status_label' => __( '已联动', 'wpdocs' ),
		'manage_label'        => __( '前往设置', 'wpdocs' ),
		'manage_url'          => Menu::url( 'settings' ),
	) );
	Wenpai_Admin_UI::unlock_gate( array(
		'requires_plugin'     => 'wpmind',
		'active'              => $wpdocs_mind_on,
		'whitelabel'          => $wpdocs_wl,
		'feature_title'       => $wpdocs_wl ? __( 'AI 文档摘要与 GEO 索引', 'wpdocs' ) : __( '文派心思 · AI 文档摘要与 GEO 索引', 'wpdocs' ),
		'feature_desc'        => $wpdocs_mind_on
			? ( $wpdocs_ai_on ? __( '已开启文档 llms.txt 索引、原始 Markdown 源与 AI 摘要问答同步。', 'wpdocs' ) : __( '已检测到 AI 引擎，可在设置页开启文档摘要与 llms.txt 同步。', 'wpdocs' ) )
			: ( $wpdocs_wl ? __( '接入站内 AI 引擎后可解锁文档摘要与 GEO 索引输出。', 'wpdocs' ) : __( '启用文派心思后解锁 AI 文档摘要、问答检索与 GEO Markdown Feed 同步。', 'wpdocs' ) ),
		'active_status_label' => __( '已联动', 'wpdocs' ),
		'manage_label'        => __( '前往设置', 'wpdocs' ),
		'manage_url'          => Menu::url( 'settings' ),
	) );
	?>
</section>
