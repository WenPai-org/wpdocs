<?php
/**
 * WPDocs v0.4.0 (文派文档) 精简静态原型生成器
 * 顶栏按模块拆分：概览 | 文档源 | 文章绑定 | 旧链跳转 | 设置。
 * 本机文档库与后台手册后置到下一阶段。
 *
 * Usage:
 *   php prototypes/wpdocs/build.php
 *   php prototypes/wpdocs/build.php --check
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$plugin_root = dirname( __DIR__, 2 );
$kit_root    = $plugin_root . '/lib/wenpai-admin-ui';
$out_dir     = __DIR__;
$check       = in_array( '--check', $argv, true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

$GLOBALS['_wp_options']    = array();
$GLOBALS['_wp_transients'] = array();

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_url_raw( $s ) { return (string) $s; }
	function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
	function esc_html__( $s ) { return esc_html( $s ); }
	function esc_attr__( $s ) { return esc_attr( $s ); }
	function esc_html_e( $s ) { echo esc_html( $s ); }
	function esc_html_x( $s ) { return esc_html( $s ); }
	function esc_attr_x( $s ) { return esc_attr( $s ); }
	function __( $s ) { return (string) $s; }
	function _x( $s ) { return (string) $s; }
	function absint( $v ) { return abs( (int) $v ); }
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_array( $args ) ) {
			$r = $args;
		} elseif ( is_object( $args ) ) {
			$r = get_object_vars( $args );
		} else {
			parse_str( (string) $args, $r );
		}
		return array_merge( (array) $defaults, $r );
	}
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_key( $s ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
	function sanitize_html_class( $s ) { return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
	function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_email( $s ) { return trim( strip_tags( (string) $s ) ); }
	function wp_unslash( $s ) { return $s; }
	function wp_kses( $s ) { return (string) $s; }
	function wp_kses_post( $s ) { return (string) $s; }
	function wp_kses_allowed_html() { return array(); }
	function is_admin() { return true; }
	function current_user_can() { return true; }
	function add_action() {}
	function add_filter() {}
	function apply_filters( $tag, $val ) { unset( $tag ); return $val; }
	function register_setting() {}
	function get_option( $k, $default = false ) {
		return array_key_exists( $k, $GLOBALS['_wp_options'] ) ? $GLOBALS['_wp_options'][ $k ] : $default;
	}
	function update_option( $k, $v ) {
		$GLOBALS['_wp_options'][ $k ] = $v;
		return true;
	}
	function get_transient( $k ) {
		return array_key_exists( $k, $GLOBALS['_wp_transients'] ) ? $GLOBALS['_wp_transients'][ $k ] : false;
	}
	function get_plugins() { return array(); }
	function is_plugin_active() { return false; }
	function get_settings_errors() { return array(); }
	function settings_fields( $group ) {
		return '<input type="hidden" name="option_page" value="' . esc_attr( (string) $group ) . '">';
	}
	function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) {
		unset( $a, $r );
		$h = '<input type="hidden" name="' . esc_attr( (string) $n ) . '" value="demo">';
		if ( $e ) {
			echo $h;
		}
		return $h;
	}
	function wp_create_nonce() { return 'demo'; }
	function admin_url( $p = '' ) { return (string) $p; }
	function network_admin_url( $p = '' ) { return (string) $p; }
	function add_query_arg( $args, $url = '' ) {
		if ( ! is_array( $args ) ) {
			return (string) $url;
		}
		return (string) $url . ( empty( $args ) ? '' : '?' . http_build_query( $args ) );
	}
	function get_bloginfo( $show = '' ) { return 'name' === $show ? '文派茶馆' : 'https://wpcy.com'; }
	function home_url( $p = '' ) { return 'https://wpcy.com' . $p; }
	function current_time() { return '2026-11-21 23:20:00'; }
	function selected( $a, $b, $e = true ) {
		$r = (string) $a === (string) $b ? ' selected="selected"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function checked( $a, $b = true, $e = true ) {
		$r = (bool) $a === (bool) $b ? ' checked="checked"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function disabled( $a, $b = true, $e = true ) {
		$r = (bool) $a === (bool) $b ? ' disabled="disabled"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function wp_json_encode( $d ) { return (string) json_encode( $d, JSON_UNESCAPED_UNICODE ); }
}

function wenpai_admin_ui_winner_dir(): string {
	return dirname( __DIR__, 2 ) . '/lib/wenpai-admin-ui';
}

foreach ( array( 'icons', 'menu', 'ui', 'action', 'capability', 'collection', 'settings', 'tools', 'shell' ) as $part ) {
	$part_file = $kit_root . '/php/class-wenpai-admin-' . $part . '.php';
	if ( is_file( $part_file ) ) {
		require_once $part_file;
	}
}

function wpdocs_proto_mark(): string {
	return '<svg viewBox="0 0 28 28" width="28" height="28" aria-hidden="true"><path fill="currentColor" d="M8 3.5h7.4L21.5 9.6V23a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 23V5A1.5 1.5 0 0 1 8 3.5zm7.2 1.3v5.1h5.1z"/></svg>';
}

function wpdocs_proto_table( array $args ): string {
	return '<div class="wenpai-table-wrap">' . Wenpai_Admin_UI::table_html( $args ) . '</div>';
}

function wpdocs_proto_wrap( string $title, string $body ): string {
	$h  = "<!DOCTYPE html>\n";
	$h .= "<!-- 由 prototypes/wpdocs/build.php 生成，请勿手工修改。 -->\n";
	$h .= "<html lang=\"zh-CN\">\n<head>\n<meta charset=\"utf-8\">\n";
	$h .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
	$h .= '<title>' . esc_html( $title ) . "</title>\n";
	foreach ( array( 'wenpai-tokens.css', 'wenpai-admin.css', 'wenpai-admin-wp.css' ) as $css ) {
		$h .= '<link rel="stylesheet" href="../../lib/wenpai-admin-ui/css/' . $css . "\">\n";
	}
	$h .= "<link rel=\"stylesheet\" href=\"../../assets/admin/admin.css\">\n";
	$h .= "<link rel=\"stylesheet\" href=\"proto-docs.css\">\n";
	$h .= "</head>\n<body class=\"wp-admin wp-core-ui wenpai-ui-page\">\n";
	$h .= $body . "\n";
	$h .= "<script src=\"../../lib/wenpai-admin-ui/js/wenpai-admin.js\"></script>\n";
	$h .= "</body>\n</html>\n";
	return $h;
}

function wpdocs_proto_shell_args( string $current ): array {
	$tabs = array(
		array( 'overview', '概览', 'overview.html', 'overview' ),
		array( 'sources', '文档源', 'sources.html', 'cloud' ),
		array( 'bindings', '文章绑定', 'bindings.html', 'link' ),
		array( 'redirects', '旧链跳转', 'redirects.html', 'map' ),
		array( 'settings', '设置', 'settings.html', 'settings' ),
	);
	$out  = array();
	foreach ( $tabs as $t ) {
		$out[] = array(
			'id'        => $t[0],
			'label'     => $t[1],
			'url'       => $t[2],
			'icon_html' => Wenpai_Admin_Icons::svg( $t[3] ),
		);
	}
	return array(
		'slug'               => 'wpdocs',
		'name'               => '文派文档',
		'mark_html'          => wpdocs_proto_mark(),
		'home_url'           => 'overview.html',
		'current'            => $current,
		'tabs'               => $out,
		'help_url'           => 'help.html',
		'help_label'         => '帮助',
		'help_icon_html'     => Wenpai_Admin_Icons::svg( 'help' ),
		'feedback_url'       => 'https://wpcy.com/support',
		'feedback_label'     => '反馈',
		'feedback_icon_html' => Wenpai_Admin_Icons::svg( 'feedback' ),
		'version'            => '文派文档 0.4.0',
		'doc_url'            => 'https://wpcy.com/document',
		'doc_label'          => '文档',
	);
}

function wpdocs_proto_in_shell( string $current, callable $cb ): string {
	$args = wpdocs_proto_shell_args( $current );
	ob_start();
	Wenpai_Admin_Shell::open( $args );
	$cb();
	Wenpai_Admin_Shell::close( $args );
	return (string) ob_get_clean();
}

function wpdocs_proto_settings_schema(): Wenpai_Admin_Settings {
	$dep_coco = array( 'field' => 'cocobook_enabled', 'value' => true, 'reason' => '开启 CocoBook 后可用' );
	$dep_git  = array( 'field' => 'git_enabled', 'value' => true, 'reason' => '开启 Git 同步后可用' );
	$fields   = array(
		'cocobook_enabled'  => array( 'type' => 'toggle', 'default' => true, 'label' => '启用 CocoBook / BookStack', 'desc' => '从远端手册拉取目录与正文缓存。', 'tab' => 'src_cocobook' ),
		'cocobook_url'      => array( 'type' => 'text', 'default' => 'https://docs.wpcy.com', 'label' => '服务地址', 'desc' => '填写以 https:// 开头的根地址。', 'depends_on' => $dep_coco, 'tab' => 'src_cocobook' ),
		'cocobook_token_id' => array( 'type' => 'text', 'default' => 'bs_tok_wpcy_prod_01', 'label' => 'Token ID', 'desc' => '只读权限 API Token ID。', 'depends_on' => $dep_coco, 'tab' => 'src_cocobook' ),
		'cocobook_token'    => array( 'type' => 'secret', 'default' => 'saved_cocobook_secret', 'label' => 'Token Secret', 'desc' => '留空则保留现有密钥。', 'depends_on' => $dep_coco, 'tab' => 'src_cocobook' ),

		'git_enabled'       => array( 'type' => 'toggle', 'default' => true, 'label' => '启用 Git 仓库同步', 'desc' => '支持 Forgejo / Gitea、GitHub、GitLab 与本地目录。', 'tab' => 'src_git' ),
		'git_provider'      => array(
			'type'       => 'select',
			'default'    => 'forgejo',
			'label'      => '托管平台',
			'desc'       => '切换平台会自动匹配对应 API 与验签头。',
			'choices'    => array(
				'forgejo' => 'Forgejo / Gitea',
				'github'  => 'GitHub（含 Enterprise）',
				'gitlab'  => 'GitLab（支持多级子组）',
				'local'   => '服务器本地目录',
			),
			'depends_on' => $dep_git,
			'tab'        => 'src_git',
		),
		'git_host_url'      => array( 'type' => 'text', 'default' => 'https://feicode.com', 'label' => '实例地址', 'desc' => '公开 GitHub 填 https://github.com。', 'depends_on' => $dep_git, 'tab' => 'src_git' ),
		'git_repo_slug'     => array( 'type' => 'text', 'default' => 'WenPai/wpcy-docs', 'label' => '主仓库路径', 'desc' => '格式 owner/repo 或 group/sub/repo。', 'depends_on' => $dep_git, 'tab' => 'src_git' ),
		'git_branch'        => array( 'type' => 'text', 'default' => 'main', 'label' => '分支', 'desc' => '默认拉取 main 分支。', 'depends_on' => $dep_git, 'tab' => 'src_git' ),
		'git_token'         => array( 'type' => 'secret', 'default' => 'saved_git_pat', 'label' => '访问令牌', 'desc' => '公开仓可留空，私有仓填只读令牌。', 'depends_on' => $dep_git, 'tab' => 'src_git' ),

		'slug_takeover'     => array( 'type' => 'toggle', 'default' => true, 'label' => '按文章别名自动匹配', 'desc' => '未手工绑定时，别名命中远端页即接管正文。', 'tab' => 'set_render' ),
		'comment_yield'     => array( 'type' => 'toggle', 'default' => true, 'label' => '自动避让重复评论区', 'desc' => '站点已有独立评论系统时隐藏远端评论。', 'tab' => 'set_render' ),
		'redirects_enabled' => array( 'type' => 'toggle', 'default' => true, 'label' => '启用旧链跳转', 'desc' => '按规则执行 301 / 410 并记录未匹配 404。', 'tab' => 'set_render' ),

		'cache_ttl'         => array( 'type' => 'number', 'default' => 600, 'min' => 60, 'max' => 86400, 'unit' => '秒', 'label' => '正文缓存时间', 'desc' => '远端超时期间返回最近一次缓存。', 'tab' => 'set_cache' ),
		'probe_interval'    => array(
			'type'    => 'select',
			'default' => '15m',
			'label'   => '健康探针频率',
			'desc'    => '定时检查源站连通性。',
			'choices' => array(
				'5m'  => '每 5 分钟',
				'15m' => '每 15 分钟',
				'1h'  => '每小时',
				'off' => '仅手动探测',
			),
			'tab'     => 'set_cache',
		),
	);

	$defaults = array();
	foreach ( $fields as $k => $f ) {
		$defaults[ $k ] = $f['default'];
	}
	update_option( 'wpdocs_settings_proto', $defaults );

	return Wenpai_Admin_Settings::register(
		'wpdocs_settings_proto',
		$fields,
		array(
			'version' => 4,
			'tools'   => array( 'plugin' => 'wpdocs' ),
		)
	);
}

function wpdocs_proto_fields( Wenpai_Admin_Settings $fw, string $tab ): string {
	$html = '';
	foreach ( $fw->fields_in_tab( $tab ) as $fid ) {
		$html .= $fw->field_html( $fid );
	}
	return $html;
}

$fw = wpdocs_proto_settings_schema();

/**
 * 1. overview.html — stat hub + two full-width cards.
 */
$page_overview = wpdocs_proto_in_shell(
	'overview',
	static function (): void {
		Wenpai_Admin_Shell::page_head(
			'概览',
			'文档源连通状态与最近动态。',
			Wenpai_Admin_UI::button_html( array( 'label' => '立即探测', 'href' => 'overview.html', 'variant' => 'secondary' ) )
		);

		echo Wenpai_Admin_UI::stat_hub_html(
			array(
				'stats' => array(
					array( 'label' => '已绑定文章', 'value' => '19', 'unit' => '篇', 'desc' => '远端全部可达' ),
					array( 'label' => '近 14 天可用率', 'value' => '99.8', 'unit' => '%', 'desc' => '最近探测 42 ms' ),
					array( 'label' => '旧链 301 命中', 'value' => '312', 'unit' => '次', 'desc' => '有效规则 46 条' ),
					array( 'label' => '待处理 404', 'value' => '2', 'unit' => '条', 'desc' => '在旧链跳转页指派' ),
				),
			)
		);

		$probe = '<details class="wpdocs-probe-fold">'
			. '<summary>4 项探针明细（近 14 天失败率 0.2%）</summary>'
			. Wenpai_Admin_UI::status_list_html(
				array(
					'items' => array(
						array( 'label' => '源站首页（HEAD）', 'value' => 'HTTP 200 · 42 ms', 'state' => 'ok', 'state_label' => '正常' ),
						array( 'label' => '站点地图（sitemap.xml）', 'value' => 'HTTP 200 · 51 ms', 'state' => 'ok', 'state_label' => '正常' ),
						array( 'label' => '目录树接口', 'value' => 'HTTP 200 · 63 ms', 'state' => 'ok', 'state_label' => '正常' ),
						array( 'label' => 'API 令牌鉴权', 'value' => '只读权限有效', 'state' => 'ok', 'state_label' => '正常' ),
					),
				)
			)
			. '</details>';

		$sources = Wenpai_Admin_UI::row_html(
			array(
				'icon'  => 'cloud',
				'state' => 'ok',
				'title' => 'CocoBook / BookStack',
				'desc'  => 'docs.wpcy.com · 3 本手册 · 上次刷新 2 小时前',
				'pill'  => array( 'text' => '已连接', 'state' => 'ok' ),
				'href'  => 'sources.html',
			)
		) . Wenpai_Admin_UI::row_html(
			array(
				'icon'  => 'server',
				'state' => 'ok',
				'title' => 'Git 仓库',
				'desc'  => 'Forgejo · WenPai/wpcy-docs · 共 3 个仓库',
				'pill'  => array( 'text' => '已启用', 'state' => 'ok' ),
				'href'  => 'sources.html',
			)
		) . $probe;

		echo Wenpai_Admin_UI::card_html(
			array(
				'title'             => '文档源',
				'sub'               => '缓存 600 秒 · 每 15 分钟巡检',
				'icon'              => 'shield-check',
				'state'             => 'ok',
				'head_actions_html' => Wenpai_Admin_UI::button_html( array( 'label' => '管理文档源', 'href' => 'sources.html', 'variant' => 'ghost' ) ),
				'body_html'         => $sources,
			)
		);

		echo Wenpai_Admin_UI::card_html(
			array(
				'title'     => '最近动态',
				'sub'       => '同步记录、别名漂移与高频 404',
				'icon'      => 'overview',
				'body_html' => Wenpai_Admin_UI::tag_feed_html(
					array(
						'items' => array(
							array( 'tag' => 'Git 同步', 'tone' => 'ok', 'title' => 'WenPai/wpcy-docs 更新 3 篇文章（main@8f4c21a）', 'url' => 'sources.html', 'when' => '12 分钟前' ),
							array( 'tag' => '未匹配 404', 'tone' => 'warn', 'title' => '/document/old-v2-auth 累计 9 次访问', 'when' => '今日', 'action_label' => '配跳转', 'action_url' => 'redirects.html' ),
							array( 'tag' => 'CocoBook', 'tone' => 'ok', 'title' => '刷新目录缓存完成（3 本手册）', 'url' => 'sources.html', 'when' => '2 小时前' ),
							array( 'tag' => '别名变动', 'tone' => 'warn', 'title' => '文章 #409 对应远端别名已变更', 'when' => '昨日', 'action_label' => '去核对', 'action_url' => 'bindings.html' ),
						),
					)
				),
			)
		);
	}
);

/**
 * 2. overview-empty.html
 */
$page_overview_empty = wpdocs_proto_in_shell(
	'overview',
	static function (): void {
		Wenpai_Admin_Shell::page_head( '概览', '还没有连接文档源。' );
		echo Wenpai_Admin_UI::card_html(
			array(
				'title'     => '先连接一个文档源',
				'icon'      => 'plug',
				'body_html' => Wenpai_Admin_UI::empty_state_html(
					array(
						'icon'    => 'cloud',
						'title'   => '还没有文档源',
						'desc'    => '支持 CocoBook / BookStack，或 Forgejo、GitHub、GitLab 仓库。旧链跳转可单独使用。',
						'actions' => array(
							array( 'label' => '连接文档源', 'href' => 'sources.html', 'variant' => 'primary' ),
							array( 'label' => '查看帮助', 'href' => 'help.html', 'variant' => 'secondary' ),
						),
					)
				),
			)
		);
	}
);

/**
 * 3. sources.html — CocoBook + Git, each own card with its sync action.
 */
$page_sources = wpdocs_proto_in_shell(
	'sources',
	static function () use ( $fw ): void {
		Wenpai_Admin_Shell::page_head( '文档源', '连接 CocoBook 与 Git 仓库，两者可同时开启。' );

		echo '<form id="wpdocs-sources-form" method="post" action="sources.html">';
		echo settings_fields( $fw->group() );

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title'             => 'CocoBook / BookStack',
				'sub'               => 'docs.wpcy.com · 3 本手册',
				'icon'              => 'cloud',
				'state'             => 'ok',
				'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '已连接', 'state' => 'ok' ) ),
			)
		);
		echo wpdocs_proto_fields( $fw, 'src_cocobook' );
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => '上次刷新 2 小时前，失败时保留现有缓存。',
				'actions' => array(
					array( 'label' => '测试连接', 'href' => 'sources.html', 'variant' => 'ghost' ),
					array( 'label' => '刷新目录', 'href' => 'sources.html', 'variant' => 'secondary' ),
				),
			)
		);
		echo Wenpai_Admin_UI::card_close_html();

		$repos = wpdocs_proto_table(
			array(
				'caption' => 'Git 仓库列表',
				'columns' => array(
					'slot'     => '槽位',
					'provider' => '平台',
					'repo'     => '仓库与分支',
					'status'   => '同步方式',
				),
				'rows'    => array(
					array( 'slot' => '#1 主仓', 'provider' => 'Forgejo', 'repo' => 'WenPai/wpcy-docs（main）', 'status' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => 'Webhook', 'state' => 'ok' ) ) ) ),
					array( 'slot' => '#2 副仓', 'provider' => 'GitHub', 'repo' => 'wenpai-org/rest-handbook（main）', 'status' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '定时拉取', 'state' => 'ok' ) ) ) ),
					array( 'slot' => '#3 副仓', 'provider' => 'GitLab', 'repo' => 'ops-team/handbook/sop（release）', 'status' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '定时拉取', 'state' => 'ok' ) ) ) ),
				),
			)
		);
		$webhook = Wenpai_Admin_UI::code_block_html(
			array(
				'code' => 'https://wpcy.com/wp-json/giw/v1/publish?source=wpdocs',
				'copy' => true,
			)
		);

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title'             => 'Git 仓库',
				'sub'               => 'Forgejo · WenPai/wpcy-docs · main@8f4c21a',
				'icon'              => 'server',
				'state'             => 'ok',
				'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '已启用', 'state' => 'ok' ) ),
			)
		);
		echo wpdocs_proto_fields( $fw, 'src_git' );
		echo Wenpai_Admin_UI::fold_list_html(
			array(
				'items' => array(
					array(
						'icon'      => 'server',
						'title'     => '全部仓库',
						'desc'      => '主仓之外的副仓，改主仓不会清空副仓',
						'pill'      => array( 'label' => '3 个', 'tone' => 'mute' ),
						'body_html' => $repos,
					),
					array(
						'icon'      => 'link',
						'title'     => 'Webhook 推送地址',
						'desc'      => '校验 GitHub、GitLab、Forgejo 三种签名',
						'body_html' => $webhook,
					),
				),
			)
		);
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => '最近推送 12 分钟前，更新 3 篇。',
				'actions' => array(
					array( 'label' => '拉取更新', 'href' => 'sources.html', 'variant' => 'secondary' ),
				),
			)
		);
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_html(
			array(
				'title'     => '同步日志',
				'sub'       => '最近 50 条手动与 Webhook 记录',
				'icon'      => 'overview',
				'body_html' => Wenpai_Admin_UI::tag_feed_html(
					array(
						'items' => array(
							array( 'tag' => 'Webhook', 'tone' => 'ok', 'title' => 'Forgejo 推送 WenPai/wpcy-docs@8f4c21a（更新 3 篇）', 'when' => '23:08' ),
							array( 'tag' => 'CocoBook', 'tone' => 'ok', 'title' => '目录索引刷新完成（3 本手册，180 ms）', 'when' => '21:45' ),
							array( 'tag' => '导入', 'tone' => 'accent', 'title' => '从《文派智储配置手册》导入 38 篇为文章', 'when' => '昨日' ),
						),
					)
				),
			)
		);

		echo Wenpai_Admin_UI::savebar_html(
			array(
				'form'         => 'wpdocs-sources-form',
				'message'      => '文档源有未保存的更改',
				'submit_label' => '保存',
			)
		);
		echo '</form>';
	}
);

/**
 * 4. bindings.html
 */
$page_bindings = wpdocs_proto_in_shell(
	'bindings',
	static function (): void {
		Wenpai_Admin_Shell::page_head(
			'文章绑定',
			'把站内文章对到远端文档页。',
			Wenpai_Admin_UI::button_html( array( 'label' => '从 CocoBook 批量导入', 'href' => 'bindings.html', 'variant' => 'secondary' ) )
		);

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => '新增绑定',
				'icon'  => 'add',
			)
		);
		echo '<form class="wpdocs-inline-form" method="post" action="bindings.html">'
			. '<label class="screen-reader-text" for="bind-post-search">搜索站内文章</label>'
			. '<input id="bind-post-search" class="wpdocs-inline-input-grow" type="text" name="post_q" placeholder="输入文章标题关键词" />'
			. '<label class="screen-reader-text" for="bind-doc-select">选择远端文档页</label>'
			. '<select id="bind-doc-select" name="doc_target">'
			. '<option value="wpcy/quick-start">wpcy-manual / quick-start</option>'
			. '<option value="wpsss/oss-domain">wpsss-doc / oss-domain</option>'
			. '</select>'
			. Wenpai_Admin_UI::button_html( array( 'type' => 'submit', 'label' => '绑定', 'variant' => 'primary' ) )
			. '</form>';
		echo Wenpai_Admin_UI::card_close_html();

		$act = static function ( array $items ): array {
			return array( 'html' => Wenpai_Admin_UI::row_actions_html( array( 'items' => $items ) ) );
		};

		echo Wenpai_Admin_UI::card_html(
			array(
				'title'     => '已绑定（19）',
				'icon'      => 'link',
				'body_html' => wpdocs_proto_table(
					array(
						'caption' => '文章绑定列表',
						'columns' => array(
							'post'   => '站内文章',
							'target' => '远端文档页',
							'remote' => '远端状态',
							'act'    => '操作',
						),
						'rows'    => array(
							array(
								'post'   => '#593 文派叶子快速上手',
								'target' => 'wpcy-manual / quick-start',
								'remote' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '正常', 'state' => 'ok' ) ) ),
								'act'    => $act( array( array( 'label' => '停用', 'href' => 'bindings.html', 'variant' => 'ghost' ), array( 'label' => '解绑', 'href' => 'bindings.html', 'variant' => 'danger' ) ) ),
							),
							array(
								'post'   => '#812 对象存储静态分离',
								'target' => 'wpsss-doc / oss-domain',
								'remote' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '正常', 'state' => 'ok' ) ) ),
								'act'    => $act( array( array( 'label' => '停用', 'href' => 'bindings.html', 'variant' => 'ghost' ), array( 'label' => '解绑', 'href' => 'bindings.html', 'variant' => 'danger' ) ) ),
							),
							array(
								'post'   => '#409 旧版接口说明',
								'target' => 'wpcy-manual / legacy-v2',
								'remote' => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '别名已变', 'state' => 'warn' ) ) ),
								'act'    => $act( array( array( 'label' => '重绑', 'href' => 'bindings.html', 'variant' => 'secondary' ) ) ),
							),
						),
					)
				),
			)
		);
	}
);

/**
 * 5. redirects.html
 */
$page_redirects = wpdocs_proto_in_shell(
	'redirects',
	static function (): void {
		Wenpai_Admin_Shell::page_head(
			'旧链跳转',
			'旧路径 301 / 410，以及未匹配的 404。',
			Wenpai_Admin_UI::button_html( array( 'label' => '导入 CSV', 'href' => 'redirects.html', 'variant' => 'secondary' ) )
		);

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => '路径测试',
				'sub'   => '不计入命中次数',
				'icon'  => 'search',
			)
		);
		echo '<form class="wpdocs-inline-form" method="get" action="redirects.html">'
			. '<label class="screen-reader-text" for="redir-test-path">测试路径</label>'
			. '<input id="redir-test-path" class="wpdocs-inline-input-grow" type="text" name="test_path" value="/document/install-guide.html" />'
			. Wenpai_Admin_UI::button_html( array( 'type' => 'submit', 'label' => '测试', 'variant' => 'secondary' ) )
			. '</form>';
		echo Wenpai_Admin_UI::preview_html(
			array(
				'state' => 'ok',
				'rows'  => array(
					array( 'k' => '命中', 'v' => 'HTTP 301 → /document/quick-start/' ),
				),
			)
		);
		echo Wenpai_Admin_UI::card_close_html();

		$bar = Wenpai_Admin_UI::list_bar_html(
			array(
				'action'  => 'redirects.html',
				'count'   => '共 48 条',
				'filters' => array(
					array(
						'name'    => 'status',
						'label'   => '按状态筛选',
						'current' => 'all',
						'options' => array(
							'all'       => '全部（48）',
							'unmatched' => '未匹配 404（2）',
							'matched'   => '301（41）',
							'gone'      => '410（5）',
						),
					),
				),
			)
		);

		$act = static function ( array $items ): array {
			return array( 'html' => Wenpai_Admin_UI::row_actions_html( array( 'items' => $items ) ) );
		};

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => '规则',
				'icon'  => 'map',
			)
		);
		echo '<div class="wpdocs-card-bar">' . $bar . '</div>';
		echo wpdocs_proto_table(
			array(
				'caption' => '旧链跳转规则表',
				'columns' => array(
					'path'   => '旧路径',
					'hits'   => array( 'label' => '命中', 'num' => true ),
					'target' => '目标',
					'state'  => '状态',
					'act'    => '操作',
				),
				'rows'    => array(
					array(
						'path'   => '/document/old-v2-auth',
						'hits'   => '9',
						'target' => '—',
						'state'  => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '404', 'state' => 'warn' ) ) ),
						'act'    => $act( array( array( 'label' => '设 301', 'href' => 'redirects.html', 'variant' => 'secondary' ), array( 'label' => '设 410', 'href' => 'redirects.html', 'variant' => 'ghost' ) ) ),
					),
					array(
						'path'   => '/document/install-guide.html',
						'hits'   => '184',
						'target' => '/document/quick-start/',
						'state'  => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '301', 'state' => 'ok' ) ) ),
						'act'    => $act( array( array( 'label' => '修改', 'href' => 'redirects.html', 'variant' => 'ghost' ) ) ),
					),
					array(
						'path'   => '/docs/deprecated-xmlrpc',
						'hits'   => '27',
						'target' => '已下线',
						'state'  => array( 'html' => Wenpai_Admin_UI::pill_html( array( 'text' => '410', 'state' => 'mute' ) ) ),
						'act'    => $act( array( array( 'label' => '修改', 'href' => 'redirects.html', 'variant' => 'ghost' ) ) ),
					),
				),
			)
		);
		echo Wenpai_Admin_UI::card_close_html();
	}
);

/**
 * 6. settings.html — behavior, cache, constants, export/import. No mode switch.
 */
$page_settings = wpdocs_proto_in_shell(
	'settings',
	static function () use ( $fw ): void {
		Wenpai_Admin_Shell::page_head( '设置', '渲染行为、缓存与配置迁移。' );

		echo '<form id="wpdocs-settings-form" method="post" action="settings.html">';
		echo settings_fields( $fw->group() );

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => '渲染与跳转',
				'icon'  => 'equalizer',
			)
		);
		echo wpdocs_proto_fields( $fw, 'set_render' );
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => '缓存与探针',
				'icon'  => 'flash',
			)
		);
		echo wpdocs_proto_fields( $fw, 'set_cache' );
		echo Wenpai_Admin_UI::fold_list_html(
			array(
				'items' => array(
					array(
						'icon'      => 'shield-check',
						'title'     => 'wp-config.php 常量',
						'desc'      => '定义常量后，对应项在后台变为只读',
						'pill'      => array( 'label' => '未锁定', 'tone' => 'mute' ),
						'body_html' => Wenpai_Admin_UI::status_list_html(
							array(
								'items' => array(
									array( 'label' => 'WPDOCS_BASE_URL / WPDOCS_TOKEN_SECRET', 'value' => '未定义' ),
									array( 'label' => 'WPDOCS_GIT_PROVIDER / WPDOCS_GIT_HOST_URL', 'value' => '未定义（兼容 WPDOCS_GIT_FORGEJO_URL）' ),
									array( 'label' => 'WPDOCS_GIT_TOKEN / WPDOCS_WEBHOOK_SECRET', 'value' => '未定义' ),
								),
							)
						),
					),
				),
			)
		);
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'actions' => array(
					array( 'type' => 'submit', 'label' => '保存设置', 'variant' => 'primary' ),
				),
			)
		);
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::savebar_html(
			array(
				'form'    => 'wpdocs-settings-form',
				'message' => '有未保存的设置更改',
			)
		);
		echo '</form>';

		$fw->render_tools(
			array(
				'reset_confirm' => '我已确认将文派文档设置恢复为默认值',
				'reset_note'    => '不会删除站内文章、绑定与跳转规则。',
			)
		);
	}
);

/**
 * 7. help.html
 */
$page_help = wpdocs_proto_in_shell(
	'help',
	static function (): void {
		Wenpai_Admin_Shell::page_head( '帮助', '常见配置步骤。' );
		echo Wenpai_Admin_UI::help_html(
			array(
				'groups' => array(
					array(
						'title'       => '连接 CocoBook / BookStack',
						'icon'        => 'cloud',
						'collapsible' => true,
						'open'        => true,
						'steps'       => array(
							array( 'title' => '在「文档源」填写地址与只读 Token', 'body' => '保存后点「测试连接」。' ),
							array( 'title' => '在「文章绑定」绑定或批量导入', 'body' => '已有文章可直接绑定远端页。' ),
						),
					),
					array(
						'title'       => '接入 Forgejo / GitHub / GitLab',
						'icon'        => 'server',
						'collapsible' => true,
						'steps'       => array(
							array( 'title' => '选择平台并填写仓库路径', 'body' => 'GitLab 支持 group/sub/repo，公开 GitHub 可不填令牌。' ),
							array( 'title' => '复制 Webhook 地址到仓库设置', 'body' => '每次推送自动更新。' ),
						),
					),
					array(
						'title'       => '处理旧链 404',
						'icon'        => 'map',
						'collapsible' => true,
						'steps'       => array(
							array( 'title' => '在「旧链跳转」按命中次数处理', 'body' => '一键设为 301 或 410。' ),
						),
					),
				),
				'links'  => array(
					array( 'label' => '文派支持论坛', 'href' => 'https://wpcy.com/support' ),
				),
			)
		);
	}
);

$pages = array(
	'index.html'          => wpdocs_proto_wrap( '概览 — 文派文档 0.4.0', $page_overview ),
	'overview.html'       => wpdocs_proto_wrap( '概览 — 文派文档 0.4.0', $page_overview ),
	'overview-empty.html' => wpdocs_proto_wrap( '概览（初始） — 文派文档 0.4.0', $page_overview_empty ),
	'sources.html'        => wpdocs_proto_wrap( '文档源 — 文派文档 0.4.0', $page_sources ),
	'bindings.html'       => wpdocs_proto_wrap( '文章绑定 — 文派文档 0.4.0', $page_bindings ),
	'redirects.html'      => wpdocs_proto_wrap( '旧链跳转 — 文派文档 0.4.0', $page_redirects ),
	'settings.html'       => wpdocs_proto_wrap( '设置 — 文派文档 0.4.0', $page_settings ),
	'help.html'           => wpdocs_proto_wrap( '帮助 — 文派文档 0.4.0', $page_help ),
);

$stale = 0;
foreach ( $pages as $file => $html ) {
	$target = $out_dir . '/' . $file;
	if ( $check ) {
		if ( ! is_file( $target ) || file_get_contents( $target ) !== $html ) {
			fwrite( STDERR, "FAIL stale prototype: {$target}\n" );
			++$stale;
		}
	} else {
		file_put_contents( $target, $html );
		fwrite( STDOUT, "wrote prototypes/wpdocs/{$file}\n" );
	}
}

if ( $check ) {
	if ( $stale > 0 ) {
		exit( 1 );
	}
	fwrite( STDOUT, 'PASS prototypes/wpdocs up to date (' . count( $pages ) . " pages)\n" );
}
