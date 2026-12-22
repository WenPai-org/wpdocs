<?php
/**
 * Unit tests for WPDocs L0 suite contracts and wenpai-admin-ui v0.15.0 integration.
 *
 * Covers:
 * - wenpai_admin_menu registration & standalone / WPCY-nested asset enqueuing
 * - wenpai_plugin_display white-label brand/title/subtitle & official link hiding
 * - wenpai_site_diagnostics & wenpai_admin_ui_site_diagnostics + zero secret leak
 * - wpcy_service_status across CocoBook / Git / Keep states
 * - Help view (Wenpai_Admin_UI::help_page + scoped affiliated_plugins)
 *
 * Run: php tests/SuiteL0ContractsTest.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/../' );
define( 'WPDOCS_VERSION', '0.4.0' );
define( 'WPDOCS_DIR', dirname( __DIR__ ) . '/' );
define( 'WPDOCS_URL', 'https://example.test/wp-content/plugins/wpdocs/' );
define( 'WPDOCS_FILE', dirname( __DIR__ ) . '/wpdocs.php' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['wp_version']          = '6.9.1';
$GLOBALS['_wpdocs_filters']     = array();
$GLOBALS['_wpdocs_options']     = array();
$GLOBALS['_wpdocs_multisite']   = false;
$GLOBALS['_wpdocs_blog_id']     = 1;
$GLOBALS['_wpdocs_enqueued_st'] = array();
$GLOBALS['_wpdocs_enqueued_sc'] = array();
$GLOBALS['_wpdocs_menus']       = array();

function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}
function esc_html__( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( string $url ): string {
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( string $url ): string {
	return trim( $url );
}
function sanitize_key( $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_html_class( $cls ): string {
	return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $cls );
}
function sanitize_text_field( $text ): string {
	return trim( (string) $text );
}
function wp_unslash( $value ) {
	return $value;
}
function untrailingslashit( string $v ): string {
	return rtrim( $v, "/\\" );
}
function absint( $v ): int {
	return abs( (int) $v );
}
function wp_parse_url( string $url ) {
	return parse_url( $url );
}
function wp_json_encode( $data ): string {
	return (string) json_encode( $data );
}
function wp_create_nonce( string $action = '' ): string {
	return 'nonce_' . $action;
}
function rest_url( string $path = '' ): string {
	return 'https://example.test/wp-json/' . ltrim( $path, '/' );
}
function admin_url( string $path = '' ): string {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}
function add_query_arg( $args, string $url ): string {
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	if ( is_array( $args ) ) {
		return $url . $sep . http_build_query( $args );
	}
	return $url;
}
function plugins_url( string $path = '', string $plugin = '' ): string {
	unset( $plugin );
	return 'https://example.test/wp-content/plugins/wpdocs/lib/wenpai-admin-ui/' . ltrim( $path, '/' );
}
function plugin_basename( string $file ): string {
	unset( $file );
	return 'wpdocs/wpdocs.php';
}
function is_multisite(): bool {
	return (bool) $GLOBALS['_wpdocs_multisite'];
}
function get_current_blog_id(): int {
	return (int) $GLOBALS['_wpdocs_blog_id'];
}
function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['_wpdocs_options'] ) ? $GLOBALS['_wpdocs_options'][ $key ] : $default;
}
function update_option( string $key, $value ): bool {
	$GLOBALS['_wpdocs_options'][ $key ] = $value;
	return true;
}
function get_site_option( string $key, $default = false ) {
	return $default;
}
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['_wpdocs_filters'][ $tag ][ $prio ][] = array( $cb, $args );
	return true;
}
function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	return add_filter( $tag, $cb, $prio, $args );
}
function has_filter( string $tag, $cb = false ) {
	if ( empty( $GLOBALS['_wpdocs_filters'][ $tag ] ) ) {
		return false;
	}
	if ( false === $cb ) {
		return true;
	}
	foreach ( $GLOBALS['_wpdocs_filters'][ $tag ] as $prio => $list ) {
		foreach ( $list as $item ) {
			if ( $item[0] === $cb ) {
				return $prio;
			}
		}
	}
	return false;
}
function apply_filters( string $tag, $value, ...$extra ) {
	if ( empty( $GLOBALS['_wpdocs_filters'][ $tag ] ) ) {
		return $value;
	}
	$buckets = $GLOBALS['_wpdocs_filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $list ) {
		foreach ( $list as $item ) {
			$args  = array_merge( array( $value ), $extra );
			$value = call_user_func_array( $item[0], array_slice( $args, 0, max( 1, (int) $item[1] ) ) );
		}
	}
	return $value;
}
function do_action( string $tag, ...$args ): void {
	if ( empty( $GLOBALS['_wpdocs_filters'][ $tag ] ) ) {
		return;
	}
	$buckets = $GLOBALS['_wpdocs_filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $list ) {
		foreach ( $list as $item ) {
			call_user_func_array( $item[0], array_slice( $args, 0, max( 0, (int) $item[1] ) ) );
		}
	}
}
function add_options_page( string $title, string $menu, string $cap, string $slug, $cb ): string {
	$GLOBALS['_wpdocs_menus'][] = array( 'parent' => 'options-general.php', 'slug' => $slug, 'title' => $title, 'label' => $menu, 'cap' => $cap, 'cb' => $cb );
	return 'settings_page_' . $slug;
}
function add_submenu_page( string $parent, string $title, string $menu, string $cap, string $slug, $cb ): string {
	$GLOBALS['_wpdocs_menus'][] = array( 'parent' => $parent, 'slug' => $slug, 'title' => $title, 'label' => $menu, 'cap' => $cap, 'cb' => $cb );
	return sanitize_key( $parent ) . '_page_' . $slug;
}
function wp_register_style( string $h, string $src = '', array $deps = array(), $ver = false ): void {
	unset( $src, $deps, $ver );
	$GLOBALS['_wpdocs_enqueued_st'][ $h ] = $GLOBALS['_wpdocs_enqueued_st'][ $h ] ?? 'registered';
}
function wp_enqueue_style( string $h, string $src = '', array $deps = array(), $ver = false ): void {
	unset( $src, $deps, $ver );
	$GLOBALS['_wpdocs_enqueued_st'][ $h ] = 'enqueued';
}
function wp_register_script( string $h, string $src = '', array $deps = array(), $ver = false, bool $footer = false ): void {
	unset( $src, $deps, $ver, $footer );
	$GLOBALS['_wpdocs_enqueued_sc'][ $h ] = $GLOBALS['_wpdocs_enqueued_sc'][ $h ] ?? 'registered';
}
function wp_enqueue_script( string $h, string $src = '', array $deps = array(), $ver = false, bool $footer = false ): void {
	unset( $src, $deps, $ver, $footer );
	$GLOBALS['_wpdocs_enqueued_sc'][ $h ] = 'enqueued';
}
function wp_localize_script( string $h, string $obj, array $data ): bool {
	unset( $h, $obj, $data );
	return true;
}

// Stub wpdb for Bind\Repository::count().
$GLOBALS['wpdb'] = new class() {
	public string $prefix = 'wp_';
	public int $total     = 5;
	public int $active    = 3;
	public function prepare( string $sql, ...$args ): string {
		foreach ( $args as $arg ) {
			if ( false !== strpos( $sql, '%d' ) ) {
				$sql = (string) preg_replace( '/%d/', (string) (int) $arg, $sql, 1 );
			} elseif ( false !== strpos( $sql, '%s' ) ) {
				$sql = (string) preg_replace( '/%s/', "'" . (string) $arg . "'", $sql, 1 );
			}
		}
		return $sql;
	}
	public function get_var( string $sql ) {
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $sql, $m ) ) {
			return $m[1];
		}
		return false !== strpos( $sql, 'WHERE status' ) ? $this->active : $this->total;
	}
};

// Load vendored wenpai-admin-ui v0.15.0 kit directly and boot it.
require_once WPDOCS_DIR . 'lib/wenpai-admin-ui/php/load.php';
do_action( 'plugins_loaded' );

require_once WPDOCS_DIR . 'src/Compat/Legacy.php';
require_once WPDOCS_DIR . 'src/Cache.php';
require_once WPDOCS_DIR . 'src/Settings.php';
require_once WPDOCS_DIR . 'src/Client.php';
require_once WPDOCS_DIR . 'src/Bind/Repository.php';
require_once WPDOCS_DIR . 'src/Admin/View.php';
require_once WPDOCS_DIR . 'src/Integration/Suite.php';
require_once WPDOCS_DIR . 'src/Admin/Menu.php';

use Wpdocs\Admin\Menu;
use Wpdocs\Integration\Suite;
use Wpdocs\Settings;

$fail = 0;
$assert = static function ( bool $cond, string $msg ) use ( &$fail ): void {
	if ( $cond ) {
		echo "ok {$msg}\n";
	} else {
		fwrite( STDERR, "FAIL {$msg}\n" );
		++$fail;
	}
};

Suite::register();

// 1. L0: wenpai_admin_menu (standalone + WPCY nested) & asset enqueue.
Menu::menu();
$found_main = false;
foreach ( $GLOBALS['_wpdocs_menus'] as $m ) {
	if ( 'wpdocs' === $m['slug'] && 'options-general.php' === $m['parent'] ) {
		$found_main = true;
	}
}
$assert( $found_main, 'Menu::menu registers wpdocs via Wenpai_Admin_Menu::register' );

// Nested under WPCY parent slug.
$GLOBALS['_wpdocs_menus'] = array();
add_filter(
	'wenpai_admin_ui_suite_parent_slug',
	static function ( $parent, $slug ) {
		return 'wpdocs' === $slug ? 'wpcy' : $parent;
	},
	10,
	2
);
Menu::menu();
$nested_ok = false;
foreach ( $GLOBALS['_wpdocs_menus'] as $m ) {
	if ( 'wpdocs' === $m['slug'] && 'wpcy' === $m['parent'] ) {
		$nested_ok = true;
	}
}
$assert( $nested_ok, 'Menu::menu nests under wpcy parent when suite_parent_slug filter active' );
$assert( str_contains( Menu::url( 'settings' ), 'admin.php?page=wpdocs&tab=settings' ), 'Menu::url switches to admin.php when nested under WPCY' );

foreach ( array( 'settings_page_wpdocs', 'wenpai_page_wpdocs', 'wpcy_page_wpdocs', '%e6%96%87%e6%b4%be_page_wpdocs' ) as $hook ) {
	$GLOBALS['_wpdocs_enqueued_st'] = array();
	$GLOBALS['_wpdocs_enqueued_sc'] = array();
	Menu::assets( $hook );
	$assert(
		'enqueued' === ( $GLOBALS['_wpdocs_enqueued_st']['wenpai-admin-ui'] ?? '' )
		&& 'enqueued' === ( $GLOBALS['_wpdocs_enqueued_st']['wpdocs-admin'] ?? '' )
		&& 'enqueued' === ( $GLOBALS['_wpdocs_enqueued_sc']['wpdocs-admin'] ?? '' ),
		"Menu::assets enqueues kit + plugin CSS/JS for hook {$hook}"
	);
}
$GLOBALS['_wpdocs_enqueued_st'] = array();
$GLOBALS['_wpdocs_enqueued_sc'] = array();
unset( $_GET['page'] );
Menu::assets( 'edit.php' );
$assert( empty( $GLOBALS['_wpdocs_enqueued_st'] ) && empty( $GLOBALS['_wpdocs_enqueued_sc'] ), 'Menu::assets skips unrelated admin hooks' );

// 2. L0: wenpai_plugin_display (default + white-label + custom URLs).
$def_disp = Suite::display();
$assert( '文派文档' === $def_disp['brand'] && 'https://wpcy.com/document' === $def_disp['docs_url'] && false === $def_disp['whitelabel'], 'wenpai_plugin_display default values' );

$GLOBALS['_wpdocs_filters']['wenpai_plugin_display'] = array(
	10 => array(
		array(
			static function ( array $d ): array {
				$d['brand']      = '企业文档中心';
				$d['whitelabel'] = true;
				return $d;
			},
			1,
		),
	),
);
$wl_disp = Suite::display();
$assert( '企业文档中心' === $wl_disp['brand'] && '企业文档中心' === $wl_disp['title'], 'wenpai_plugin_display overrides brand and title under white-label' );
$assert( '' === $wl_disp['homepage_url'] && '' === $wl_disp['docs_url'] && '' === $wl_disp['feedback_url'], 'wenpai_plugin_display strips official wpcy.com links under white-label' );
$assert( true === $wl_disp['whitelabel'] && true === $wl_disp['hide_links'], 'wenpai_plugin_display sets whitelabel and hide_links flags' );

$GLOBALS['_wpdocs_filters']['wenpai_plugin_display'] = array(
	10 => array(
		array(
			static function ( array $d ): array {
				$d['hide_links']   = true;
				$d['docs_url']     = 'https://docs.agency.example/manual';
				$d['feedback_url'] = 'https://support.agency.example/tickets';
				return $d;
			},
			1,
		),
	),
);
$custom_disp = Suite::display();
$assert( '' === $custom_disp['homepage_url'], 'hide_links still clears uncustomized official homepage_url' );
$assert( 'https://docs.agency.example/manual' === $custom_disp['docs_url'], 'hide_links preserves custom agency docs_url' );
$assert( 'https://support.agency.example/tickets' === $custom_disp['feedback_url'], 'hide_links preserves custom agency feedback_url' );
unset( $GLOBALS['_wpdocs_filters']['wenpai_plugin_display'] );

// 3. L0: wenpai_site_diagnostics + wenpai_admin_ui_site_diagnostics + ZERO secret leak.
$sentinels = array(
	'SECRET_BOOKSTACK_ID_1001',
	'SECRET_BOOKSTACK_KEY_2002',
	'SECRET_REFRESH_HOOK_3003',
	'SECRET_GIT_PAT_4004',
	'SECRET_GIT_WEBHOOK_5005',
	'SECRET_URL_USER_6006',
	'SECRET_URL_PASS_7007',
	'SECRET_QUERY_TOK_8008',
	'SECRET_GIT_PASS_9009',
	'SECRET_ERR_RAW_0101',
);
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array(
	'content_mode'       => Settings::CONTENT_COCOBOOK,
	'mode'               => Settings::MODE_ALL,
	'base_url'           => 'https://SECRET_URL_USER_6006:SECRET_URL_PASS_7007@docs.private.example/?token=SECRET_QUERY_TOK_8008',
	'token_id'           => 'SECRET_BOOKSTACK_ID_1001',
	'token_secret'       => 'SECRET_BOOKSTACK_KEY_2002',
	'refresh_secret'     => 'SECRET_REFRESH_HOOK_3003',
	'git_provider'       => 'gitlab',
	'git_host_url'       => 'https://git:SECRET_GIT_PASS_9009@gitlab.private.example/',
	'git_token'          => 'SECRET_GIT_PAT_4004',
	'git_webhook_secret' => 'SECRET_GIT_WEBHOOK_5005',
	'git_repositories'   => array(
		1 => array( 'username' => 'acme/docs', 'repository' => 'manual', 'branch' => 'main' ),
	),
);
$GLOBALS['_wpdocs_options']['wpdocs_health'] = array(
	'down'  => false,
	'fails' => 0,
	'error' => 'auth failed SECRET_ERR_RAW_0101',
);
$GLOBALS['_wpdocs_multisite'] = true;
$GLOBALS['_wpdocs_blog_id']   = 7;
$GLOBALS['_wpdocs_options']['active_plugins'] = array( 'wpmind/wpmind.php' );

$diag_primary = apply_filters( 'wenpai_site_diagnostics', array() );
$diag_alias   = apply_filters( 'wenpai_admin_ui_site_diagnostics', array() );

$assert( isset( $diag_primary['wpdocs'] ) && isset( $diag_alias['wpdocs'] ), 'both diagnostics filters populate wpdocs key' );
$entry = $diag_primary['wpdocs'];
foreach ( array( 'slug', 'name', 'label', 'plugin_name', 'version', 'status', 'summary', 'items' ) as $req_key ) {
	$assert( array_key_exists( $req_key, $entry ), "diagnostics entry includes {$req_key}" );
}
$assert( 'wpdocs' === $entry['slug'] && 'ok' === $entry['status'], 'diagnostics slug and ok status' );
$assert( count( $entry['items'] ) >= 6, 'diagnostics contains all 6 core runtime items' );

$diag_blob = wp_json_encode( $diag_primary ) . "\n" . wp_json_encode( $diag_alias ) . "\n" . Suite::diagnostics_copy_text( $entry );
$assert( str_contains( $diag_blob, '文档站读取' ), 'diagnostics covers docs source mode' );
$assert( str_contains( $diag_blob, 'GitLab' ), 'diagnostics covers Git provider type' );
$assert( str_contains( $diag_blob, '3 篇' ) && str_contains( $diag_blob, '5 篇' ), 'diagnostics covers bound docs count' );
$assert( str_contains( $diag_blob, 'GEO' ), 'diagnostics covers WPMind GEO export status' );
$assert( str_contains( $diag_blob, 'site-7' ), 'diagnostics covers multisite cache isolation scope' );
$assert( str_contains( $diag_blob, 'WordPress 6.9.1' ) && str_contains( $diag_blob, PHP_VERSION ), 'diagnostics covers WP and PHP versions' );

// 4. L0: wpcy_service_status across states.
$svc_coco_ok = apply_filters( 'wpcy_service_status', array(), array() );
$assert(
	isset( $svc_coco_ok['wpdocs'] )
	&& true === $svc_coco_ok['wpdocs']['configured']
	&& true === $svc_coco_ok['wpdocs']['active']
	&& 'ok' === $svc_coco_ok['wpdocs']['state']
	&& str_contains( $svc_coco_ok['wpdocs']['settings_url'], 'page=wpdocs' ),
	'wpcy_service_status reports configured/active ok for healthy CocoBook'
);

$svc_blob = wp_json_encode( $svc_coco_ok );
foreach ( $sentinels as $secret ) {
	$assert( ! str_contains( $diag_blob, $secret ), "zero secret leak in diagnostics for {$secret}" );
	$assert( ! str_contains( $svc_blob, $secret ), "zero secret leak in wpcy_service_status for {$secret}" );
}

// CocoBook failing -> bad.
$GLOBALS['_wpdocs_options']['wpdocs_health'] = array( 'down' => true, 'fails' => 3, 'error' => 'SECRET_ERR_RAW_0101' );
$svc_bad = apply_filters( 'wpcy_service_status', array(), array() );
$assert( 'bad' === $svc_bad['wpdocs']['state'], 'wpcy_service_status reports bad when CocoBook API is down' );
$assert( ! str_contains( wp_json_encode( $svc_bad ), 'SECRET_ERR_RAW_0101' ), 'failing status never leaks raw error string' );

// CocoBook unconfigured -> warn.
$GLOBALS['_wpdocs_options']['wpdocs_health']   = array();
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array( 'content_mode' => Settings::CONTENT_COCOBOOK, 'base_url' => '', 'token_id' => '', 'token_secret' => '' );
$svc_unconf = apply_filters( 'wpcy_service_status', array(), array() );
$assert( false === $svc_unconf['wpdocs']['configured'] && false === $svc_unconf['wpdocs']['active'] && 'warn' === $svc_unconf['wpdocs']['state'], 'wpcy_service_status reports warn when CocoBook unconfigured' );

// Git mode configured (GitHub + 1 repo) -> ok.
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array(
	'content_mode'     => Settings::CONTENT_GIT,
	'git_provider'     => 'github',
	'git_repositories' => array(
		1 => array( 'username' => 'WenPai-org', 'repository' => 'docs', 'branch' => 'main' ),
	),
);
$svc_git_ok = apply_filters( 'wpcy_service_status', array(), array() );
$assert( true === $svc_git_ok['wpdocs']['configured'] && 'ok' === $svc_git_ok['wpdocs']['state'] && str_contains( $svc_git_ok['wpdocs']['summary'], 'GitHub' ), 'wpcy_service_status reports ok with GitHub provider in Git mode' );

// Git mode unconfigured -> warn.
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array(
	'content_mode'       => Settings::CONTENT_GIT,
	'git_provider'       => 'forgejo',
	'git_repositories'   => array(),
	'git_base_directory' => '',
);
$svc_git_warn = apply_filters( 'wpcy_service_status', array(), array() );
$assert( false === $svc_git_warn['wpdocs']['configured'] && 'warn' === $svc_git_warn['wpdocs']['state'], 'wpcy_service_status reports warn when Git mode has no repos or local dir' );

// Keep mode -> ok.
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array( 'content_mode' => Settings::CONTENT_KEEP );
$svc_keep = apply_filters( 'wpcy_service_status', array(), array() );
$assert( true === $svc_keep['wpdocs']['configured'] && 'ok' === $svc_keep['wpdocs']['state'], 'wpcy_service_status reports ok in keep mode' );

// 5. Help view renders via Wenpai_Admin_UI::help_page + scoped affiliated_plugins.
$GLOBALS['_wpdocs_options']['wpdocs_settings'] = array(
	'content_mode'       => Settings::CONTENT_COCOBOOK,
	'mode'               => Settings::MODE_ALL,
	'base_url'           => 'https://SECRET_URL_USER_6006:SECRET_URL_PASS_7007@docs.private.example/',
	'token_id'           => 'SECRET_BOOKSTACK_ID_1001',
	'token_secret'       => 'SECRET_BOOKSTACK_KEY_2002',
	'git_token'          => 'SECRET_GIT_PAT_4004',
	'git_webhook_secret' => 'SECRET_GIT_WEBHOOK_5005',
);
ob_start();
include WPDOCS_DIR . 'src/Admin/views/help.php';
$help_html = (string) ob_get_clean();

$assert( str_contains( $help_html, 'wenpai-help-page' ), 'help.php renders via Wenpai_Admin_UI::help_page()' );
$assert( str_contains( $help_html, '文派叶子' ) && str_contains( $help_html, '文派心思' ) && str_contains( $help_html, '笔笙' ), 'help.php affiliated_plugins shows wp-china-yes, wpmind, and bisheng' );
$assert( ! str_contains( $help_html, '文派别名' ) && ! str_contains( $help_html, '文派头像' ) && ! str_contains( $help_html, '文派智储' ), 'help.php affiliated_plugins excludes unrelated plugins' );
foreach ( $sentinels as $secret ) {
	$assert( ! str_contains( $help_html, $secret ), "help.php leaks zero secret for {$secret}" );
}

// White-label help view hides official wpcy.com links.
$GLOBALS['_wpdocs_filters']['wenpai_plugin_display'] = array(
	10 => array(
		array(
			static function ( array $d ): array {
				$d['brand']      = '客户知识库';
				$d['whitelabel'] = true;
				$d['hide_links'] = true;
				return $d;
			},
			1,
		),
	),
);
ob_start();
include WPDOCS_DIR . 'src/Admin/views/help.php';
$help_wl_html = (string) ob_get_clean();
$assert( ! str_contains( $help_wl_html, 'wpcy.com' ), 'help.php emits zero wpcy.com links under white-label' );

if ( $fail > 0 ) {
	exit( 1 );
}
echo "ALL PASS\n";
