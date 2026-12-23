<?php
/**
 * Overview (档 A：概览 = 现在怎样).
 * 两卡：内容从哪来；探测与健康。配置去设置；动作去工具。
 *
 * @package Wpdocs
 * @var array<string,mixed> $st
 */

use Wpdocs\Admin\View;
use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$home_ok   = ! empty( $st['home']['ok'] );
$site_ok   = ! empty( $st['sitemap']['ok'] );
$tree_skip = ! empty( $st['tree']['skipped'] );
$tree_ok   = ! empty( $st['tree']['ok'] );
$bind_n    = (int) \Wpdocs\Bind\Repository::count();
$redir_n   = (int) \Wpdocs\Redirect\Repository::count();
$base_show = Settings::base_url();
$content   = Settings::content_mode();
$content_lab = array(
	Settings::CONTENT_KEEP     => __( '保留正文', 'wpdocs' ),
	Settings::CONTENT_COCOBOOK => __( '文档站读取', 'wpdocs' ),
	Settings::CONTENT_GIT      => __( 'Git 写入', 'wpdocs' ),
);
$mode      = Settings::mode();
$mode_lab  = array(
	Settings::MODE_OFF   => __( '关闭', 'wpdocs' ),
	Settings::MODE_PILOT => __( '试点', 'wpdocs' ),
	Settings::MODE_ALL   => __( '全部', 'wpdocs' ),
);
$mode_txt = ( $content_lab[ $content ] ?? $content );
if ( Settings::CONTENT_COCOBOOK === $content ) {
	$mode_txt .= ' · ' . ( $mode_lab[ $mode ] ?? $mode );
}

$fmt_probe = static function ( array $p ) use ( $base_show ): string {
	$code = (int) ( $p['code'] ?? 0 );
	$ms   = (int) ( $p['ms'] ?? 0 );
	$err  = (string) ( $p['error'] ?? '' );
	if ( $err ) {
		return sprintf( '%s · %dms', $err, $ms );
	}
	if ( 0 === $code && 0 === $ms && '' === $base_show ) {
		return __( '尚未探测', 'wpdocs' );
	}
	return sprintf( '%d · %dms', $code, $ms );
};

$refresh = '<a class="btn btn-ghost" href="' . esc_url( \Wpdocs\Admin\Menu::url( 'overview', '', 'refresh=1' ) ) . '">' . esc_html__( '重新探测', 'wpdocs' ) . '</a>';

View::page_head(
	__( '概览', 'wpdocs' ),
	__( '内容从哪来、连接是否通、绑定与跳转。配置去设置；动作去工具。', 'wpdocs' ),
	$refresh
);
View::saved_notice();
View::error_notice();
if ( ! class_exists( \Wpdocs\Admin\MultisiteUI::class, false ) && is_readable( WPDOCS_DIR . 'src/Admin/MultisiteUI.php' ) ) {
	require_once WPDOCS_DIR . 'src/Admin/MultisiteUI.php';
}
\Wpdocs\Admin\MultisiteUI::render_subsite_banner();

$configured   = Settings::is_configured() || ( '' !== $base_show );
$empty_maps   = ( 0 === $bind_n && 0 === $redir_n );
$probe_failed = ( '' !== $base_show && ! $home_ok && ! ( $site_ok || ( ! $tree_skip && $tree_ok ) ) );
$show_next    = false;
$git_url      = (string) Settings::get( 'git_forgejo_url' );
$git_repos    = Settings::git_repositories();
$git_has_repo = false;
foreach ( $git_repos as $gr ) {
	if ( is_array( $gr ) && '' !== (string) ( $gr['username'] ?? '' ) && '' !== (string) ( $gr['repository'] ?? '' ) ) {
		$git_has_repo = true;
		break;
	}
}

if ( Settings::CONTENT_GIT === $content && '' === $git_url ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'settings' ), 'state' => 'accent', 'title' => __( '还没配 Forgejo', 'wpdocs' ), 'desc' => __( '当前是 Git 写入。先在设置填写 Forgejo 地址、Token 与仓库。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去设置', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'settings' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_GIT === $content && ! $git_has_repo && '' === (string) Settings::get( 'git_base_directory' ) ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'settings' ), 'state' => 'accent', 'title' => __( '还没填仓库', 'wpdocs' ), 'desc' => __( '填写 owner/name，再到工具 → 同步拉取。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去设置', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'settings' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_KEEP === $content && $empty_maps ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'link' ), 'state' => 'accent', 'title' => __( '还没有绑定或跳转', 'wpdocs' ), 'desc' => __( '保留正文时，绑定用于一次性导入；跳转处理旧路径。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去工具', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'tools', 'bindings' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_COCOBOOK === $content && '' === $base_show ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'settings' ), 'state' => 'accent', 'title' => __( '还没连上 CocoBook', 'wpdocs' ), 'desc' => __( '当前是文档站读取。先在设置填写地址与 Token。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去设置', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'settings' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_COCOBOOK === $content && ! Settings::is_configured() ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'plug' ), 'state' => 'warn', 'title' => __( '还没填 API Token', 'wpdocs' ), 'desc' => __( '搜索、同步书目和接口探测需要 Token ID 与 Secret。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去设置', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'settings' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_COCOBOOK === $content && $probe_failed ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'external' ), 'state' => 'bad', 'title' => __( '暂时无法探测 CocoBook', 'wpdocs' ), 'desc' => __( '请检查地址后重试。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '重新探测', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'overview', '', 'refresh=1' ) ) ) ) );
		?>
	<?php
elseif ( Settings::CONTENT_COCOBOOK === $content && $empty_maps ) :
	$show_next = true;
	?>
	<?php
		Wenpai_Admin_UI::next( array( 'icon_html' => View::icon( 'link' ), 'state' => 'accent', 'title' => __( '还没有绑定或跳转', 'wpdocs' ), 'desc' => __( '在工具里添加绑定，或同步书目后按标签对应文章。', 'wpdocs' ), 'actions' => array( array( 'label' => __( '去工具', 'wpdocs' ), 'variant' => 'primary', 'href' => \Wpdocs\Admin\Menu::url( 'tools', 'bindings' ) ) ) ) );
		?>
	<?php
endif;

if ( '' !== $base_show && ! $home_ok && ( $site_ok || ( ! $tree_skip && $tree_ok ) ) && ! $show_next ) :
	?>
	<div class="notice warn"><span><?php esc_html_e( '首页探测超时或失败，但站点地图或发布树仍可达。可点「重新探测」再试。', 'wpdocs' ); ?></span></div>
	<?php
endif;

$drift = \Wpdocs\Bind\DriftCheck::last();
$drift_bad = (int) ( $drift['broken'] ?? 0 ) + (int) ( $drift['stale'] ?? 0 ) + (int) ( $drift['forbidden'] ?? 0 );
if ( $drift_bad > 0 ) :
	?>
	<div class="notice warn"><span><?php
		echo esc_html(
			sprintf(
				/* translators: 1: broken, 2: stale, 3: forbidden */
				__( '绑定抽检：%1$d 失效、%2$d 别名已变、%3$d 无权限。到工具 → 绑定查看「远端」列。', 'wpdocs' ),
				(int) ( $drift['broken'] ?? 0 ),
				(int) ( $drift['stale'] ?? 0 ),
				(int) ( $drift['forbidden'] ?? 0 )
			)
		);
	?></span>
		<a href="<?php echo esc_url( \Wpdocs\Admin\Menu::url( 'tools', 'bindings' ) ); ?>"><?php esc_html_e( '打开绑定', 'wpdocs' ); ?></a>
	</div>
	<?php
endif;

$consistency = isset( $drift['consistency'] ) && is_array( $drift['consistency'] ) ? $drift['consistency'] : array();
$map_conflicts = (int) ( $consistency['conflict'] ?? 0 );
if ( $map_conflicts > 0 ) :
	?>
	<div class="notice warn"><span><?php
		echo esc_html(
			sprintf(
				/* translators: %d: conflicting mappings */
				__( '映射不一致：%d 篇文章的绑定与文档站标签指向不同页面。文档站标签优先生效，请到工具 → 绑定核对。', 'wpdocs' ),
				$map_conflicts
			)
		);
	?></span>
		<a href="<?php echo esc_url( \Wpdocs\Admin\Menu::url( 'tools', 'bindings' ) ); ?>"><?php esc_html_e( '打开绑定', 'wpdocs' ); ?></a>
	</div>
	<?php
endif;

$mx  = \Wpdocs\Metrics::snapshot( $st );
$cov = isset( $mx['bindings'] ) && is_array( $mx['bindings'] ) ? $mx['bindings'] : array();
$ratio = $cov['ratio'] ?? null;
$cov_detail = sprintf(
	'%d / %d',
	(int) ( $cov['active'] ?? 0 ),
	(int) ( $cov['eligible'] ?? 0 )
);
if ( null !== $ratio ) {
	$cov_detail .= ' · ' . (string) round( (float) $ratio * 100, 1 ) . '%';
}
$unm    = (int) ( $mx['redirects']['unmatched'] ?? 0 );
$hist_n = (int) ( $mx['history']['days'] ?? 0 );
$fail_r = $mx['probe']['fail_rate_14d'] ?? null;
$samp   = (int) ( $mx['probe']['samples'] ?? 0 );
$fail_detail = $samp > 0 && null !== $fail_r
	? sprintf(
		/* translators: 1: percent, 2: sample days */
		__( '%1$s%% · %2$d 日样本', 'wpdocs' ),
		(string) round( (float) $fail_r * 100, 1 ),
		$samp
	)
	: __( '尚无日检样本', 'wpdocs' );

$api = isset( $st['api'] ) && is_array( $st['api'] ) ? $st['api'] : array( 'skipped' => true );
$show_coco_health = ( Settings::CONTENT_COCOBOOK === $content || Settings::CONTENT_KEEP === $content || '' !== $base_show );

$api_skipped   = empty( $api ) || ! empty( $api['skipped'] ) || empty( $api['configured'] );
$api_bad       = ! $api_skipped && empty( $api['ok'] );
$probe_bad_n   = 0;
$probe_skip_n  = 0;
if ( '' !== $base_show && ! $home_ok ) {
	++$probe_bad_n;
}
if ( '' !== $base_show && ! $site_ok ) {
	++$probe_bad_n;
}
if ( $tree_skip ) {
	++$probe_skip_n;
} elseif ( '' !== $base_show && ! $tree_ok ) {
	++$probe_bad_n;
}
if ( $api_skipped ) {
	++$probe_skip_n;
} elseif ( $api_bad ) {
	++$probe_bad_n;
}
$probe_sum = sprintf( __( '逐项探测 · %d 项', 'wpdocs' ), 4 );
if ( $probe_bad_n > 0 ) {
	$probe_sum .= ' · ' . sprintf( __( '%d 异常', 'wpdocs' ), $probe_bad_n );
} elseif ( $probe_skip_n > 0 ) {
	$probe_sum .= ' · ' . sprintf( __( '%d 跳过', 'wpdocs' ), $probe_skip_n );
}
?>

<section class="card">
	<h2 class="section-title"><?php esc_html_e( '内容从哪来', 'wpdocs' ); ?></h2>
	<p class="section-desc"><?php echo esc_html( sprintf( __( '版本 %s。主路径只走一条。', 'wpdocs' ), WPDOCS_VERSION ) ); ?></p>
	<?php
	View::status_row(
		array(
			'title'      => __( '主选择', 'wpdocs' ),
			'detail'     => $mode_txt,
			'icon'       => 'flash',
			'pill'       => Settings::CONTENT_KEEP === $content ? __( '不换正文', 'wpdocs' ) : __( '已选用', 'wpdocs' ),
			'pill_class' => Settings::CONTENT_KEEP === $content ? 'warn' : 'ok',
			'tile_class' => Settings::CONTENT_KEEP === $content ? 'warn' : 'ok',
		)
	);
	if ( Settings::CONTENT_GIT === $content ) {
		$git_detail = '' !== $git_url ? $git_url : __( '未填写 Forgejo', 'wpdocs' );
		if ( $git_has_repo ) {
			foreach ( $git_repos as $gr ) {
				if ( is_array( $gr ) && '' !== (string) ( $gr['username'] ?? '' ) && '' !== (string) ( $gr['repository'] ?? '' ) ) {
					$git_detail = (string) $gr['username'] . '/' . (string) $gr['repository'];
					break;
				}
			}
		}
		View::status_row(
			array(
				'title'      => __( '仓库', 'wpdocs' ),
				'detail'     => $git_detail,
				'icon'       => 'server',
				'pill'       => $git_has_repo || '' !== (string) Settings::get( 'git_base_directory' ) ? __( '已配', 'wpdocs' ) : __( '待填', 'wpdocs' ),
				'pill_class' => $git_has_repo || '' !== (string) Settings::get( 'git_base_directory' ) ? 'ok' : 'warn',
				'tile_class' => $git_has_repo || '' !== (string) Settings::get( 'git_base_directory' ) ? 'ok' : 'warn',
			)
		);
	} elseif ( '' !== $base_show || Settings::CONTENT_COCOBOOK === $content ) {
		View::status_row(
			array(
				'title'      => __( 'CocoBook', 'wpdocs' ),
				'detail'     => '' !== $base_show ? $base_show : __( '未填写', 'wpdocs' ),
				'url'        => '' !== $base_show,
				'icon'       => 'external',
				'pill'       => $home_ok ? __( '已连接', 'wpdocs' ) : ( '' !== $base_show ? __( '探测失败', 'wpdocs' ) : __( '未连接', 'wpdocs' ) ),
				'pill_class' => $home_ok ? 'ok' : ( '' !== $base_show ? 'bad' : 'warn' ),
				'tile_class' => $home_ok ? 'ok' : ( '' !== $base_show ? 'bad' : 'warn' ),
			)
		);
	}
	View::status_row(
		array(
			'title'      => __( '绑定', 'wpdocs' ),
			'detail'     => $cov_detail,
			'icon'       => 'link',
			'pill'       => $bind_n > 0 ? __( '已有', 'wpdocs' ) : __( '空', 'wpdocs' ),
			'pill_class' => $bind_n > 0 ? 'ok' : 'warn',
			'tile_class' => $bind_n > 0 ? 'ok' : 'warn',
		)
	);
	View::status_row(
		array(
			'title'      => __( '跳转', 'wpdocs' ),
			'detail'     => $hist_n > 0
				? sprintf(
					/* translators: 1: redirect count, 2: unmatched */
					__( '%1$d 条 · 未匹配 %2$d', 'wpdocs' ),
					$redir_n,
					$unm
				)
				: (string) $redir_n,
			'icon'       => 'share',
			'pill'       => $redir_n > 0 ? ( $unm > 0 ? __( '有缺口', 'wpdocs' ) : __( '已有', 'wpdocs' ) ) : __( '空', 'wpdocs' ),
			'pill_class' => $redir_n > 0 && $unm <= 0 ? 'ok' : 'warn',
			'tile_class' => $redir_n > 0 && $unm <= 0 ? 'ok' : 'warn',
		)
	);
	?>
	<div class="wenpai-actions">
		<a class="btn btn-ghost" href="<?php echo esc_url( \Wpdocs\Admin\Menu::url( 'settings' ) ); ?>"><?php esc_html_e( '打开设置', 'wpdocs' ); ?></a>
		<a class="btn btn-ghost" href="<?php echo esc_url( \Wpdocs\Admin\Menu::url( 'tools' ) ); ?>"><?php esc_html_e( '打开工具', 'wpdocs' ); ?></a>
	</div>
</section>

<?php if ( $show_coco_health ) : ?>
<section class="card wpdocs-status-stack">
	<h2 class="section-title"><?php esc_html_e( '探测与健康', 'wpdocs' ); ?></h2>
	<p class="section-desc"><?php esc_html_e( '发布树只读，不写 CocoBook。', 'wpdocs' ); ?></p>
	<?php
	View::status_row(
		array(
			'title'      => __( '探测失败率', 'wpdocs' ),
			'detail'     => $fail_detail,
			'icon'       => 'server',
			'pill'       => null !== $fail_r && (float) $fail_r > 0.2 ? __( '偏高', 'wpdocs' ) : ( $samp > 0 ? __( '正常', 'wpdocs' ) : __( '等待', 'wpdocs' ) ),
			'pill_class' => null !== $fail_r && (float) $fail_r > 0.2 ? 'bad' : ( $samp > 0 ? 'ok' : 'warn' ),
			'tile_class' => null !== $fail_r && (float) $fail_r > 0.2 ? 'bad' : ( $samp > 0 ? 'ok' : 'warn' ),
		)
	);
	?>
	<details<?php echo $probe_bad_n > 0 ? ' open' : ''; ?>>
		<summary><?php echo esc_html( $probe_sum ); ?></summary>
	<?php
	View::status_row(
		array(
			'title'      => __( '首页', 'wpdocs' ),
			'detail'     => $fmt_probe( (array) ( $st['home'] ?? array() ) ),
			'icon'       => 'home',
			'pill'       => $home_ok ? __( '正常', 'wpdocs' ) : ( '' !== $base_show ? __( '失败', 'wpdocs' ) : __( '等待', 'wpdocs' ) ),
			'pill_class' => $home_ok ? 'ok' : ( '' !== $base_show ? 'bad' : 'warn' ),
			'tile_class' => $home_ok ? 'ok' : ( '' !== $base_show ? 'bad' : 'warn' ),
		)
	);
	View::status_row(
		array(
			'title'      => __( '站点地图', 'wpdocs' ),
			'detail'     => $fmt_probe( (array) ( $st['sitemap'] ?? array() ) ),
			'icon'       => 'map',
			'pill'       => $site_ok ? __( '正常', 'wpdocs' ) : ( '' !== $base_show ? __( '异常', 'wpdocs' ) : __( '等待', 'wpdocs' ) ),
			'pill_class' => $site_ok ? 'ok' : 'warn',
			'tile_class' => $site_ok ? 'ok' : 'warn',
		)
	);
	if ( $tree_skip ) {
		View::status_row(
			array(
				'title'      => __( '发布树', 'wpdocs' ),
				'detail'     => __( '已跳过', 'wpdocs' ),
				'icon'       => 'server',
				'pill'       => __( '已跳过', 'wpdocs' ),
				'pill_class' => 'warn',
				'tile_class' => 'warn',
			)
		);
	} else {
		View::status_row(
			array(
				'title'      => __( '发布树', 'wpdocs' ),
				'detail'     => $fmt_probe( (array) ( $st['tree'] ?? array() ) ),
				'icon'       => 'server',
				'pill'       => $tree_ok ? __( '正常', 'wpdocs' ) : __( '失败', 'wpdocs' ),
				'pill_class' => $tree_ok ? 'ok' : 'bad',
				'tile_class' => $tree_ok ? 'ok' : 'bad',
			)
		);
	}
	if ( $api_skipped ) {
		View::status_row(
			array(
				'title'      => __( '接口', 'wpdocs' ),
				'detail'     => __( '未配置 Token，搜索与同步不可用', 'wpdocs' ),
				'icon'       => 'plug',
				'pill'       => __( '已跳过', 'wpdocs' ),
				'pill_class' => 'warn',
				'tile_class' => 'warn',
			)
		);
	} else {
		$api_ok  = ! empty( $api['ok'] );
		$api_ver = (string) ( $api['version'] ?? '' );
		$api_ms  = (int) ( $api['ms'] ?? 0 );
		$api_err = (string) ( $api['error'] ?? '' );
		$detail  = $api_ok
			? ( '' !== $api_ver ? sprintf( '%s · %dms', $api_ver, $api_ms ) : sprintf( '%dms', $api_ms ) )
			: ( '' !== $api_err ? sprintf( '%s · %dms', $api_err, $api_ms ) : sprintf( '%dms', $api_ms ) );
		View::status_row(
			array(
				'title'      => __( '接口', 'wpdocs' ),
				'detail'     => $detail,
				'icon'       => 'plug',
				'pill'       => $api_ok ? __( '已连接', 'wpdocs' ) : __( '探测失败', 'wpdocs' ),
				'pill_class' => $api_ok ? 'ok' : 'bad',
				'tile_class' => $api_ok ? 'ok' : 'bad',
			)
		);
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
	<h2 class="section-title"><?php esc_html_e( '生态联动', 'wpdocs' ); ?></h2>
	<p class="section-desc"><?php esc_html_e( '正文管理、CocoBook 读取、Git 写入与旧链跳转保持独立可用；按需启用套件中枢解锁白标与 AI 文档能力。', 'wpdocs' ); ?></p>
	<?php
	Wenpai_Admin_UI::unlock_gate(
		array(
			'requires_plugin'     => 'wp-china-yes',
			'active'              => $wpdocs_wpcy_on,
			'whitelabel'          => $wpdocs_wl,
			'feature_title'       => __( '文派叶子 · 白标与套件线路', 'wpdocs' ),
			'feature_desc'        => $wpdocs_wpcy_on
				? ( Settings::suite_whitelabel_sync_enabled()
					? __( '已启用全套白标外链隐藏与套件加速线路继承。', 'wpdocs' )
					: __( '已检测到文派叶子，可在设置页按需开启白标与套件加速线路继承。', 'wpdocs' ) )
				: __( '启用文派叶子后解锁文档站全套白标隐藏与套件加速线路继承。', 'wpdocs' ),
			'active_status_label' => __( '已联动', 'wpdocs' ),
			'manage_label'        => __( '前往设置', 'wpdocs' ),
			'manage_url'          => \Wpdocs\Admin\Menu::url( 'settings' ),
		)
	);
	Wenpai_Admin_UI::unlock_gate(
		array(
			'requires_plugin'     => 'wpmind',
			'active'              => $wpdocs_mind_on,
			'whitelabel'          => $wpdocs_wl,
			'feature_title'       => __( '文派心思 · AI 文档摘要与 GEO 索引', 'wpdocs' ),
			'feature_desc'        => $wpdocs_mind_on
				? ( $wpdocs_ai_on
					? __( '已联动文派心思，文档 llms.txt 索引、原始 Markdown 源与 AI 摘要问答同步已开启。', 'wpdocs' )
					: __( '已检测到文派心思，AI 文档摘要与 llms.txt 同步当前在设置页处于关闭状态。', 'wpdocs' ) )
				: __( '启用文派心思（WPMind）后解锁 AI 文档摘要、问答检索与 GEO Markdown Feed 同步。', 'wpdocs' ),
			'active_status_label' => __( '已联动', 'wpdocs' ),
			'manage_label'        => __( '前往设置', 'wpdocs' ),
			'manage_url'          => \Wpdocs\Admin\Menu::url( 'settings' ),
		)
	);
	?>
</section>
