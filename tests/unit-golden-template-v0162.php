<?php
/**
 * Offline Golden Template (v0.16.2 + core v0.2.0) contract suite for WPDocs (Profile M2).
 *
 * Covers:
 *  1. Multisite M2 (`MODE_SITE_ONLY`) isolation, `WPDOCS_*` constant locking, secret-free config export,
 *     `should_hide_subsite_menu()` enforcement, subsite M2 scope banner, Network Admin policy screen,
 *     and `wp_delete_site` per-site cleanup (`register_site_delete_cleanup`).
 *  2. `SuiteRegistrar` M2 coexistence with `Wpdocs\Integration\Suite` L0 filters + D-54 opt-in `UsageBeacon`
 *     (default OFF, zero-PII features, white-label suppression, EcoServiceGuard sync, help page UI).
 *  3. `DEMO-STD-2026-21` `DemoCatalog` + `DemoFixtures` + `DemoCliCommand` (`production` refusal,
 *     idempotent `_wpdocs_demo_backup`, all 4 presets, lossless `reset`, zero leftover `_wpdocs_demo_*`).
 *  4. `.tushuo/wpdocs.json` schema, 4 shots, credential blur masks, `.distignore`, and `FORBIDDEN_PREFIXES`.
 *
 * Run:
 *   php tests/unit-golden-template-v0162.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'WPDOCS_VERSION', '0.4.0' );
define( 'WPDOCS_DIR', dirname( __DIR__ ) . '/' );
define( 'WPDOCS_URL', 'https://example.test/wp-content/plugins/wpdocs/' );
define( 'WPDOCS_FILE', dirname( __DIR__ ) . '/wpdocs.php' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WPDOCS_BASE_URL', 'https://wpcy.com/document' );

$wpdocs_gt_tmp = sys_get_temp_dir() . '/wpdocs-gt-' . uniqid( '', true );
mkdir( $wpdocs_gt_tmp . '/wp-content', 0755, true );
define( 'WP_CONTENT_DIR', $wpdocs_gt_tmp . '/wp-content' );

$GLOBALS['wp_version']            = '6.9.1';
$GLOBALS['_gt_multisite']         = true;
$GLOBALS['_gt_network_admin']     = false;
$GLOBALS['_gt_blog_id']           = 1;
$GLOBALS['_gt_caps']              = array(
	'manage_options'         => true,
	'manage_network_options' => true,
);
$GLOBALS['_gt_site_options']      = array();
$GLOBALS['_gt_blog_options']      = array(
	1 => array(),
	2 => array(),
	3 => array(),
);
$GLOBALS['_gt_filters']           = array();
$GLOBALS['_gt_menus']             = array();
$GLOBALS['_gt_scheduled']         = array();
$GLOBALS['_gt_redirect_url']      = '';
$GLOBALS['_gt_dropped_tables']    = array();
$GLOBALS['wpdocs_test_env_type']  = 'production';

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		/** @var mixed */
		private $data;

		/** @param mixed $data */
		public function __construct( string $code = '', string $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->message;
		}
		/** @return mixed */
		public function get_error_data() {
			return $this->data;
		}
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}
function __( string $t, string $d = 'default' ): string {
	unset( $d );
	return $t;
}
function _e( string $t, string $d = 'default' ): void {
	unset( $d );
	echo $t;
}
function _x( string $t, string $c, string $d = 'default' ): string {
	unset( $c, $d );
	return $t;
}
function esc_html__( string $t, string $d = 'default' ): string {
	unset( $d );
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function esc_attr__( string $t, string $d = 'default' ): string {
	unset( $d );
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function esc_html_e( string $t, string $d = 'default' ): void {
	echo esc_html__( $t, $d );
}
function esc_html( string $t ): string {
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( string $t ): string {
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function esc_url( string $u ): string {
	return htmlspecialchars( $u, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( string $u ): string {
	return trim( $u );
}
function esc_textarea( string $t ): string {
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function wp_kses_post( string $h ): string {
	return $h;
}
function wp_kses( string $h ): string {
	return $h;
}
function wp_kses_allowed_html( $context = 'post' ): array {
	unset( $context );
	return array();
}
function wp_strip_all_tags( string $s ): string {
	return trim( strip_tags( $s ) );
}
function sanitize_key( $k ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function sanitize_html_class( $c ): string {
	return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $c );
}
function sanitize_text_field( $s ): string {
	return trim( (string) $s );
}
function sanitize_textarea_field( $s ): string {
	return trim( (string) $s );
}
function sanitize_title( $s ): string {
	return strtolower( trim( (string) preg_replace( '/[^A-Za-z0-9_\-]+/', '-', (string) $s ), '-' ) );
}
function wp_unslash( $v ) {
	return $v;
}
function absint( $v ): int {
	return abs( (int) $v );
}
function untrailingslashit( string $s ): string {
	return rtrim( $s, "/\\" );
}
function trailingslashit( string $s ): string {
	return rtrim( $s, "/\\" ) . '/';
}
function wp_parse_args( $args, array $defaults = array() ): array {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}
function wp_parse_url( string $url, int $component = -1 ) {
	return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
}
function wp_json_encode( $v ): string {
	return (string) json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}
function checked( $checked, $current = true, bool $display = true ): string {
	$out = ( (string) $checked === (string) $current ) ? 'checked="checked"' : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function selected( $selected, $current = true, bool $display = true ): string {
	$out = ( (string) $selected === (string) $current ) ? 'selected="selected"' : '';
	if ( $display ) {
		echo $out;
	}
	return $out;
}
function is_multisite(): bool {
	return (bool) $GLOBALS['_gt_multisite'];
}
function is_network_admin(): bool {
	return (bool) $GLOBALS['_gt_network_admin'];
}
function is_admin(): bool {
	return true;
}
function get_current_blog_id(): int {
	return (int) $GLOBALS['_gt_blog_id'];
}
function switch_to_blog( int $blog_id ): bool {
	$GLOBALS['_gt_prev_blog'] = $GLOBALS['_gt_blog_id'];
	$GLOBALS['_gt_blog_id']   = $blog_id;
	if ( ! isset( $GLOBALS['_gt_blog_options'][ $blog_id ] ) ) {
		$GLOBALS['_gt_blog_options'][ $blog_id ] = array();
	}
	return true;
}
function restore_current_blog(): bool {
	$GLOBALS['_gt_blog_id'] = (int) ( $GLOBALS['_gt_prev_blog'] ?? 1 );
	return true;
}
function current_user_can( string $cap ): bool {
	return ! empty( $GLOBALS['_gt_caps'][ $cap ] );
}
function get_option( string $k, $default = false ) {
	$b = (int) $GLOBALS['_gt_blog_id'];
	return array_key_exists( $k, $GLOBALS['_gt_blog_options'][ $b ] ?? array() )
		? $GLOBALS['_gt_blog_options'][ $b ][ $k ]
		: $default;
}
function update_option( string $k, $v, $autoload = null ): bool {
	unset( $autoload );
	$b = (int) $GLOBALS['_gt_blog_id'];
	$GLOBALS['_gt_blog_options'][ $b ][ $k ] = $v;
	return true;
}
function delete_option( string $k ): bool {
	$b = (int) $GLOBALS['_gt_blog_id'];
	unset( $GLOBALS['_gt_blog_options'][ $b ][ $k ] );
	return true;
}
function delete_blog_option( int $blog_id, string $k ): bool {
	unset( $GLOBALS['_gt_blog_options'][ $blog_id ][ $k ] );
	return true;
}
function get_site_option( string $k, $default = false ) {
	return array_key_exists( $k, $GLOBALS['_gt_site_options'] ) ? $GLOBALS['_gt_site_options'][ $k ] : $default;
}
function update_site_option( string $k, $v ): bool {
	$GLOBALS['_gt_site_options'][ $k ] = $v;
	return true;
}
function delete_site_option( string $k ): bool {
	unset( $GLOBALS['_gt_site_options'][ $k ] );
	return true;
}
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['_gt_filters'][ $tag ][ $prio ][] = array( $cb, $args );
	return true;
}
function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	return add_filter( $tag, $cb, $prio, $args );
}
function apply_filters( string $tag, $val, ...$extra ) {
	if ( empty( $GLOBALS['_gt_filters'][ $tag ] ) ) {
		return $val;
	}
	$buckets = $GLOBALS['_gt_filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $list ) {
		foreach ( $list as $item ) {
			$all = array_merge( array( $val ), $extra );
			$val = call_user_func_array( $item[0], array_slice( $all, 0, max( 1, (int) $item[1] ) ) );
		}
	}
	return $val;
}
function do_action( string $tag, ...$args ): void {
	if ( empty( $GLOBALS['_gt_filters'][ $tag ] ) ) {
		return;
	}
	$buckets = $GLOBALS['_gt_filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $list ) {
		foreach ( $list as $item ) {
			call_user_func_array( $item[0], array_slice( $args, 0, max( 0, (int) $item[1] ) ) );
		}
	}
}
function admin_url( string $p = '' ): string {
	return 'https://example.test/wp-admin/' . ltrim( $p, '/' );
}
function network_admin_url( string $p = '' ): string {
	return 'https://example.test/wp-admin/network/' . ltrim( $p, '/' );
}
function rest_url( string $p = '' ): string {
	return 'https://example.test/wp-json/' . ltrim( $p, '/' );
}
function plugins_url( string $p = '', string $plugin = '' ): string {
	unset( $plugin );
	return 'https://example.test/wp-content/plugins/wpdocs/lib/wenpai-admin-ui/' . ltrim( $p, '/' );
}
function plugin_basename( string $f ): string {
	unset( $f );
	return 'wpdocs/wpdocs.php';
}
function add_query_arg( $args, string $url = '' ): string {
	if ( ! is_array( $args ) || array() === $args ) {
		return $url;
	}
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function wp_create_nonce( string $a = '' ): string {
	return 'nonce_' . $a;
}
function wp_generate_password( int $length = 12, bool $special_chars = true, bool $extra_special_chars = false ): string {
	unset( $special_chars, $extra_special_chars );
	return substr( str_repeat( 'w9x8y7z6', 10 ), 0, max( 1, $length ) );
}
function wp_nonce_field( $action = -1, string $name = '_wpnonce', bool $referer = true, bool $display = true ): string {
	unset( $referer );
	$h = '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce_' . esc_attr( (string) $action ) . '" />';
	if ( $display ) {
		echo $h;
	}
	return $h;
}
function check_admin_referer( $action = -1, string $query_arg = '_wpnonce' ): bool {
	unset( $action, $query_arg );
	return true;
}
function wp_safe_redirect( string $location ): bool {
	$GLOBALS['_gt_redirect_url'] = $location;
	return true;
}
function add_options_page( string $t, string $m, string $c, string $s, $cb ): string {
	$GLOBALS['_gt_menus'][] = array( 'parent' => 'options-general.php', 'slug' => $s, 'title' => $t, 'menu' => $m, 'cap' => $c, 'cb' => $cb );
	return 'settings_page_' . $s;
}
function add_submenu_page( string $p, string $t, string $m, string $c, string $s, $cb ): string {
	$GLOBALS['_gt_menus'][] = array( 'parent' => $p, 'slug' => $s, 'title' => $t, 'menu' => $m, 'cap' => $c, 'cb' => $cb );
	return sanitize_key( $p ) . '_page_' . $s;
}
function wp_next_scheduled( string $hook ) {
	return $GLOBALS['_gt_scheduled'][ $hook ] ?? false;
}
function wp_schedule_event( int $ts, string $rec, string $hook ): bool {
	unset( $rec );
	$GLOBALS['_gt_scheduled'][ $hook ] = $ts;
	return true;
}
function wp_unschedule_event( int $ts, string $hook ): bool {
	unset( $ts );
	unset( $GLOBALS['_gt_scheduled'][ $hook ] );
	return true;
}
function wp_clear_scheduled_hook( string $hook ): int {
	unset( $GLOBALS['_gt_scheduled'][ $hook ] );
	return 1;
}

$GLOBALS['wpdb'] = new class() {
	public string $prefix      = 'wp_';
	public string $base_prefix = 'wp_';
	public function get_blog_prefix( int $blog_id = 1 ): string {
		return 1 === $blog_id ? 'wp_' : "wp_{$blog_id}_";
	}
	public function prepare( string $q, ...$args ): string {
		foreach ( $args as $a ) {
			$q = (string) preg_replace( '/%[ds]/', is_int( $a ) ? (string) $a : "'" . (string) $a . "'", $q, 1 );
		}
		return $q;
	}
	public function get_var( string $sql ) {
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $sql, $m ) ) {
			return $m[1];
		}
		return 2;
	}
	public function query( string $sql ): int {
		if ( str_starts_with( $sql, 'DROP TABLE' ) ) {
			$GLOBALS['_gt_dropped_tables'][] = $sql;
		}
		return 1;
	}
};

require_once WPDOCS_DIR . 'lib/wenpai-admin-ui/php/load.php';
require_once WPDOCS_DIR . 'lib/wenpai-admin-ui/core/load.php';
wenpai_plugin_core_boot();
do_action( 'plugins_loaded' );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Wpdocs\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$rel  = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file = WPDOCS_DIR . 'src/' . $rel . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

use WenPai\PluginCore\Ecosystem\SuiteRegistrar;
use WenPai\PluginCore\Storage\MultisiteOptionStore;
use Wpdocs\Admin\Menu;
use Wpdocs\Admin\MultisiteUI;
use Wpdocs\Demo\DemoCatalog;
use Wpdocs\Demo\DemoCliCommand;
use Wpdocs\Demo\DemoFixtures;
use Wpdocs\Integration\Suite;
use Wpdocs\MultisiteStore;
use Wpdocs\Settings;
use Wpdocs\Telemetry;

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
		echo "ok {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL {$label}\n" );
	}
};

// =========================================================================
// 1. Multisite M2 (MODE_SITE_ONLY) Isolation, Provenance, Menu Policy & Cleanup
// =========================================================================
$store = MultisiteStore::store( true );
$assert( $store instanceof MultisiteOptionStore, 'MultisiteStore::store() returns MultisiteOptionStore' );
$assert( MultisiteOptionStore::MODE_SITE_ONLY === $store->get_mode(), 'WPDocs uses M2 MODE_SITE_ONLY' );
$assert( isset( $GLOBALS['wpdocs_ms_store'] ) && $GLOBALS['wpdocs_ms_store'] === $store, 'Global wpdocs_ms_store handle exposed' );

// Subsite 1 vs Subsite 2 strict isolation.
switch_to_blog( 1 );
Settings::save(
	array(
		'content_mode' => Settings::CONTENT_COCOBOOK,
		'site_tag'     => 'blog-one-kb',
		'token_id'     => 'tok_blog_1',
		'token_secret' => 'sec_blog_1',
		'redirects'    => '1',
	)
);
switch_to_blog( 2 );
Settings::save(
	array(
		'content_mode'  => Settings::CONTENT_GIT,
		'git_provider'  => 'forgejo',
		'git_host_url'  => 'https://example.test/forgejo',
		'git_token'     => 'pat_blog_2',
		'git_repo_slug' => 'subsite2/handbook',
	)
);

switch_to_blog( 1 );
$assert( Settings::CONTENT_COCOBOOK === Settings::content_mode() && 'blog-one-kb' === Settings::get( 'site_tag' ), 'Blog 1 retains its isolated CocoBook config' );
switch_to_blog( 2 );
$assert( Settings::CONTENT_GIT === Settings::content_mode() && 'forgejo' === Settings::git_provider(), 'Blog 2 retains its isolated Git config' );

// Constant override provenance (`WPDOCS_BASE_URL` defined at top).
$fields = Settings::inspect_fields();
$assert( isset( $fields['base_url'] ) && 'constant' === $fields['base_url']['source'] && true === $fields['base_url']['readonly'], 'WPDOCS_BASE_URL constant reports constant provenance and readonly=true' );
$assert( 'https://wpcy.com/document' === Settings::base_url(), 'Settings::base_url() honors WPDOCS_BASE_URL constant' );

// Export strips all 5 secret keys unconditionally.
$exported    = MultisiteStore::export_config();
$export_json = wp_json_encode( $exported );
$assert( 'wpdocs' === ( $exported['plugin'] ?? '' ) && 'site' === ( $exported['scope'] ?? '' ), 'export_config identifies plugin=wpdocs and scope=site' );
$assert( ! str_contains( $export_json, 'pat_blog_2' ) && ! str_contains( $export_json, 'token_secret' ), 'export_config strips git_token and token_secret' );

// Hide subsite menu policy: blocks subsite admin, keeps Super Admin visible.
$GLOBALS['_gt_caps']['manage_network_options'] = false;
$forbidden = MultisiteStore::set_subsite_menu_hidden( true );
$assert( is_wp_error( $forbidden ), 'Non-Super-Admin cannot mutate subsite menu visibility policy' );

$GLOBALS['_gt_caps']['manage_network_options'] = true;
$assert( true === MultisiteStore::set_subsite_menu_hidden( true ), 'Super Admin enables hide_subsite_menu' );
$assert( true === MultisiteStore::is_subsite_menu_hidden(), 'is_subsite_menu_hidden reflects saved network flag' );
$assert( false === MultisiteStore::should_hide_subsite_menu(), 'Super Admin still sees subsite menu when hidden' );

$GLOBALS['_gt_caps']['manage_network_options'] = false;
$assert( true === MultisiteStore::should_hide_subsite_menu(), 'Regular subsite admin has menu hidden when policy active' );
$GLOBALS['_gt_menus'] = array();
Menu::menu();
$assert( array() === $GLOBALS['_gt_menus'], 'Menu::menu() skips registering wpdocs menu for regular subsite admin when hidden' );

$GLOBALS['_gt_caps']['manage_network_options'] = true;
MultisiteStore::set_subsite_menu_hidden( false );

// Subsite M2 scope banner & Network Admin UI render cleanly.
$banner_html = MultisiteUI::subsite_scope_banner_html();
$assert( str_contains( $banner_html, 'wenpai-ms-scope' ) && str_contains( $banner_html, '子站独立' ), 'MultisiteUI renders subsite isolation scope banner without internal M2 code' );

MultisiteUI::register();
MultisiteUI::register_network_menu();
$found_net_menu = false;
foreach ( $GLOBALS['_gt_menus'] as $m ) {
	if ( 'settings.php' === $m['parent'] && MultisiteUI::NETWORK_PAGE_SLUG === $m['slug'] ) {
		$found_net_menu = true;
	}
}
$assert( $found_net_menu, 'MultisiteUI registers settings.php?page=wpdocs-network' );

ob_start();
MultisiteUI::render_network_page();
$net_page_html = (string) ob_get_clean();
$assert( str_contains( $net_page_html, 'wenpai-ms-scope' ) && str_contains( $net_page_html, 'hide_subsite_menu' ), 'Network Admin M2 policy screen renders scope banner and hide-menu toggle' );

$_POST['hide_subsite_menu'] = '1';
MultisiteUI::handle_network_save();
$assert( true === MultisiteStore::is_subsite_menu_hidden() && str_contains( $GLOBALS['_gt_redirect_url'], 'updated=1' ), 'MultisiteUI::handle_network_save persists hide_subsite_menu and redirects' );
MultisiteStore::set_subsite_menu_hidden( false );

// `wp_delete_site` per-site cleanup (`register_site_delete_cleanup`).
MultisiteStore::register_hooks();
switch_to_blog( 3 );
update_option( 'wpdocs_settings', array( 'site_tag' => 'blog-3' ) );
update_option( 'wpdocs_state', array( 'result' => 'unchanged' ) );
update_option( 'wpdocs_telemetry_opt_in', 1 );
update_option( '_wpdocs_demo_state', array( 'active' => true ) );
$blog3_cache = WP_CONTENT_DIR . '/cache/wpdocs/site-3';
mkdir( $blog3_cache, 0755, true );
file_put_contents( $blog3_cache . '/catalog.json', '{}' );
switch_to_blog( 1 );

$GLOBALS['_gt_dropped_tables'] = array();
do_action( 'wp_delete_site', (object) array( 'blog_id' => 3 ) );
$assert( empty( $GLOBALS['_gt_blog_options'][3] ), 'wp_delete_site purges all WPDocs per-site options on deleted blog 3' );
$assert( ! is_dir( $blog3_cache ), 'wp_delete_site removes isolated disk cache directory for blog 3' );
$assert( count( $GLOBALS['_gt_dropped_tables'] ) === 2, 'wp_delete_site drops wp_3_wpdocs_bindings and wp_3_wpdocs_redirects' );

// =========================================================================
// 2. SuiteRegistrar M2 Coexistence + D-54 UsageBeacon Opt-In Telemetry
// =========================================================================
Telemetry::init();
$assert( true === Telemetry::register_suite(), 'Telemetry::register_suite() registers WPDocs with SuiteRegistrar' );
Suite::register();

$beacon = SuiteRegistrar::beacon( 'wpdocs' );
$assert( null !== $beacon, 'SuiteRegistrar exposes UsageBeacon instance for wpdocs' );
$assert( false === Telemetry::is_opted_in(), 'D-54 telemetry opt-in is strictly false by default' );
$assert( false === wp_next_scheduled( Telemetry::CRON_HOOK ), 'UsageBeacon cron is NOT scheduled when opted out' );

// Diagnostics & service status merge SuiteRegistrar (priority 10) + Integration\Suite (priority 20).
$diag = apply_filters( 'wenpai_site_diagnostics', array() );
$assert(
	isset( $diag['wpdocs']['multisite'] )
	&& 'M2' === ( $diag['wpdocs']['multisite']['profile'] ?? '' )
	&& 'site_only' === ( $diag['wpdocs']['multisite']['mode'] ?? '' )
	&& count( $diag['wpdocs']['items'] ?? array() ) >= 6,
	'wenpai_site_diagnostics merges SuiteRegistrar M2 metadata with WPDocs 6-item diagnostics'
);

$svc = apply_filters( 'wpcy_service_status', array(), array() );
$assert(
	isset( $svc['wpdocs']['status'], $svc['wpdocs']['action_url'], $svc['wpdocs']['pill'] )
	&& array_key_exists( 'configured', $svc['wpdocs'] ),
	'wpcy_service_status merges SuiteRegistrar status fields with WPDocs L0 contract'
);

// Opt-in toggle schedules cron and enables EcoServiceGuard; opt-out unschedules cleanly.
Telemetry::set_opt_in( true );
$assert( true === Telemetry::is_opted_in(), 'Telemetry::set_opt_in(true) enables opt-in' );
$assert( false !== wp_next_scheduled( Telemetry::CRON_HOOK ), 'UsageBeacon weekly cron schedules when opted in' );

$features = Telemetry::enabled_features();
$feat_str = wp_json_encode( $features );
$assert( in_array( 'multisite_m2', $features, true ) && ! str_contains( $feat_str, 'sec_blog_1' ) && ! str_contains( $feat_str, 'example.test' ), 'Telemetry features contain anonymous flags only (zero tokens/URLs)' );

// Help page renders telemetry toggle normally, and suppresses under white-label.
ob_start();
include WPDOCS_DIR . 'src/Admin/views/help.php';
$help_default = (string) ob_get_clean();
$assert( str_contains( $help_default, 'wenpai-help-telemetry' ) && ! str_contains( $help_default, 'updates.wenpai.net' ), 'Help page renders D-54 telemetry opt-in card without leaking internal hostname' );

add_filter(
	'wenpai_plugin_display',
	static function ( array $d ): array {
		$d['brand']      = '私有文档台';
		$d['whitelabel'] = true;
		$d['hide_links'] = true;
		return $d;
	},
	30,
	1
);
$assert( false === Telemetry::is_opted_in(), 'Telemetry::is_opted_in() forced false under white-label' );
ob_start();
include WPDOCS_DIR . 'src/Admin/views/help.php';
$help_wl = (string) ob_get_clean();
$assert( ! str_contains( $help_wl, 'wenpai-help-telemetry' ), 'Help page suppresses telemetry card under white-label' );
unset( $GLOBALS['_gt_filters']['wenpai_plugin_display'][30] );

Telemetry::set_opt_in( false );
$assert( false === Telemetry::is_opted_in() && false === wp_next_scheduled( Telemetry::CRON_HOOK ), 'Telemetry::set_opt_in(false) disables opt-in and clears cron' );

// =========================================================================
// 3. Standard Demo-Data Fixture Pack (DEMO-STD-2026-21)
// =========================================================================
switch_to_blog( 1 );
delete_option( 'wpdocs_log' );
update_option(
	'wpdocs_settings',
	array(
		'content_mode' => Settings::CONTENT_KEEP,
		'site_tag'     => 'pre-demo-original-tag',
	)
);

// Refuses in production without --allow-prod.
$GLOBALS['wpdocs_test_env_type'] = 'production';
$prod_err = DemoFixtures::seed( 'demo', false );
$assert( is_wp_error( $prod_err ) && 'wpdocs_demo_production_refused' === $prod_err->get_error_code(), 'DemoFixtures::seed refuses in production without allow_prod' );

$prod_reset_err = DemoFixtures::reset( false );
$assert( is_wp_error( $prod_reset_err ), 'DemoFixtures::reset refuses in production without allow_prod' );

// Development environment seeds all 4 presets idempotently without overwriting initial backup.
$GLOBALS['wpdocs_test_env_type'] = 'development';
foreach ( array( 'empty', 'error', 'multisite', 'demo' ) as $st_name ) {
	$seeded = DemoFixtures::seed( $st_name );
	$assert( is_array( $seeded ) && $st_name === ( $seeded['state'] ?? '' ), "DemoFixtures::seed succeeds for state={$st_name}" );
}
$status = DemoFixtures::status();
$assert( true === $status['active'] && 'demo' === $status['state'] && true === $status['has_backup'], 'DemoFixtures::status reports active demo state and backup present' );
$assert( 'wenpai-docs' === Settings::get( 'site_tag' ) && Settings::CONTENT_COCOBOOK === Settings::content_mode(), 'Seeded demo state populates Chinese knowledge-base settings' );

// Reset restores exact prior options and leaves zero `_wpdocs_demo_*` keys.
$reset_res = DemoFixtures::reset();
$assert( is_array( $reset_res ) && true === ( $reset_res['reset'] ?? false ), 'DemoFixtures::reset succeeds' );
$assert( 'pre-demo-original-tag' === Settings::get( 'site_tag' ) && Settings::CONTENT_KEEP === Settings::content_mode(), 'DemoFixtures::reset restores exact pre-demo wpdocs_settings' );
$assert( false === get_option( 'wpdocs_log', false ), 'DemoFixtures::reset deletes options that did not exist prior to seeding' );
$assert( false === get_option( DemoFixtures::BACKUP_OPTION, false ) && false === get_option( DemoFixtures::STATE_OPTION, false ), 'Zero _wpdocs_demo_* keys remain after reset' );
$assert( class_exists( DemoCliCommand::class ), 'DemoCliCommand class loads cleanly' );

// =========================================================================
// 4. Declarative Tushuo Recipe (.tushuo/wpdocs.json) & Packaging Hygiene
// =========================================================================
$recipe_path = WPDOCS_DIR . '.tushuo/wpdocs.json';
$assert( is_file( $recipe_path ), '.tushuo/wpdocs.json exists' );
$recipe = json_decode( (string) file_get_contents( $recipe_path ), true );
$assert( is_array( $recipe ) && 'wpdocs' === ( $recipe['plugin'] ?? '' ) && 'tutorial' === ( $recipe['preset'] ?? '' ), '.tushuo/wpdocs.json declares plugin=wpdocs and preset=tutorial' );
$shots = is_array( $recipe['shots'] ?? null ) ? $recipe['shots'] : array();
$assert( count( $shots ) >= 4, '.tushuo/wpdocs.json defines 4 tutorial shots' );

$root_admin_path = (string) ( $recipe['wpAdminPath'] ?? '' );
$assert( '' !== $root_admin_path && ! str_starts_with( $root_admin_path, 'http' ), '.tushuo/wpdocs.json top-level wpAdminPath is portable' );
$mask_selectors = array();
foreach ( $shots as $shot ) {
	$shot_label = (string) ( $shot['name'] ?? $shot['id'] ?? 'unnamed' );
	$shot_path  = (string) ( $shot['wpAdminPath'] ?? $root_admin_path );
	foreach ( $shot['do'] ?? array() as $step ) {
		if ( is_array( $step ) && ! empty( $step['goto'] ) ) {
			$shot_path = (string) $step['goto'];
		}
	}
	$assert( '' !== $shot_path && ! str_starts_with( $shot_path, 'http' ), "Shot {$shot_label} uses portable wpAdminPath" );
	$assert( count( $shot['marks'] ?? array() ) >= 3, "Shot {$shot_label} defines >= 3 labeled callout marks" );
	foreach ( $shot['masks'] ?? array() as $mask ) {
		$mode = (string) ( $mask['mode'] ?? $mask['style'] ?? '' );
		if ( 'blur' === $mode ) {
			$mask_selectors[] = (string) ( $mask['sel'] ?? $mask['selector'] ?? '' );
		}
	}
}
$mask_blob = implode( ' ', $mask_selectors );
foreach ( array( 'base_url', 'token_id', 'token_secret', 'refresh_secret', 'git_token', 'git_webhook_secret' ) as $sensitive_field ) {
	$assert( str_contains( $mask_blob, $sensitive_field ), "Tushuo masks blur sensitive field {$sensitive_field}" );
}

$distignore = (string) file_get_contents( WPDOCS_DIR . '.distignore' );
$build_cand = (string) file_get_contents( WPDOCS_DIR . 'scripts/build-candidate.py' );
$assert( str_contains( $distignore, '.tushuo' ), '.distignore excludes .tushuo directory' );
$assert( str_contains( $build_cand, '".tushuo/"' ), 'scripts/build-candidate.py FORBIDDEN_PREFIXES blocks .tushuo/' );

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED {$failed} assertions\n" );
	exit( 1 );
}
echo "ALL PASS ({$passed}/{$passed} assertions)\n";
exit( 0 );
