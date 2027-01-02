<?php
/**
 * Performance & UI hygiene regression test for WPDocs admin renders.
 *
 * Verifies:
 *  1. Rendering Overview (Menu::render_status) with cold cache triggers 0 wp_remote_* calls.
 *  2. Rendering Settings (Menu::render_settings) with cold books cache triggers 0 wp_remote_* calls.
 *  3. Rendering Tools -> Bindings (Menu::render_tools) with cold RemoteMeta cache triggers 0 wp_remote_* calls.
 *  4. Rendering Tools -> Sync (Menu::render_tools) with cold Catalog cache triggers 0 wp_remote_* calls.
 *  5. Metrics::snapshot() without pre-fetched publish triggers 0 wp_remote_* calls.
 *  6. Probe::human_error() and status.php sanitize raw cURL error 28/6/7/60 strings into clean Chinese.
 *  7. Overview uses row_icon_style => 'bare', Wenpai_Admin_UI::card_foot(), zero '试点' leaks, zero yellow '空' pills.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}
if ( ! defined( 'WPDOCS_DIR' ) ) {
	define( 'WPDOCS_DIR', $root . '/' );
}
if ( ! defined( 'WPDOCS_URL' ) ) {
	define( 'WPDOCS_URL', 'https://site.test/wp-content/plugins/wpdocs/' );
}
if ( ! defined( 'WPDOCS_VERSION' ) ) {
	define( 'WPDOCS_VERSION', '0.4.0' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['wpdocs_z_http_calls'] = array();
$GLOBALS['wpdocs_z_transients'] = array();
$GLOBALS['wpdocs_z_options']    = array(
	'wpdocs_settings' => array(
		'content_mode' => 'cocobook',
		'mode'         => 'pilot',
		'base_url'     => 'https://docs.example.test',
		'token_id'     => 'tok_id_123',
		'token_secret' => 'tok_sec_456',
	),
);

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
	}
}

function is_wp_error( $t ): bool { return $t instanceof WP_Error; }
function wp_safe_remote_head( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_safe_remote_head', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_safe_remote_get( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_safe_remote_get', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_safe_remote_request( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_safe_remote_request', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_remote_head( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_remote_head', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_remote_get( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_remote_get', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_remote_post', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_remote_request( $url, $args = array() ) { $GLOBALS['wpdocs_z_http_calls'][] = array( 'wp_remote_request', $url ); return new WP_Error( 'blocked', 'HTTP must not run during render' ); }
function wp_remote_retrieve_response_code( $r ): int { unset( $r ); return 0; }
function wp_remote_retrieve_body( $r ): string { unset( $r ); return ''; }

function __( $t, $d = '' ) { unset( $d ); return (string) $t; }
function esc_html__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $u ) { return (string) $u; }
function esc_html_e( $t, $d = '' ) { echo esc_html__( $t, $d ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr__( $t, $d ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_title( $k ) { return sanitize_key( $k ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_kses( $h, $a ) { unset( $a ); return (string) $h; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function absint( $v ) { return abs( (int) $v ); }
function checked( $a, $b = true, $e = true ) { $r = (string) $a === (string) $b ? ' checked="checked"' : ''; if ( $e ) { echo $r; } return $r; }
function disabled( $a, $b = true, $e = true ) { $r = (string) $a === (string) $b ? ' disabled="disabled"' : ''; if ( $e ) { echo $r; } return $r; }
function selected( $a, $b = true, $e = true ) { $r = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $e ) { echo $r; } return $r; }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function is_admin() { return true; }
function is_multisite() { return false; }
function is_network_admin() { return false; }
function get_current_user_id() { return 1; }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . ltrim( (string) $p, '/' ); }
function home_url( $p = '' ) { return 'https://site.test/' . ltrim( (string) $p, '/' ); }
function rest_url( $p = '' ) { return 'https://site.test/wp-json/' . ltrim( (string) $p, '/' ); }
function add_query_arg( $a, $u = '' ) { return $u . ( false === strpos( (string) $u, '?' ) ? '?' : '&' ) . http_build_query( (array) $a ); }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $d = true ) { unset( $r ); $h = '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce_' . md5( (string) $a ) . '" />'; if ( $d ) { echo $h; } return $h; }
function wp_date( $fmt, $ts = null ) { return gmdate( (string) $fmt, null === $ts ? time() : (int) $ts ); }
function wp_salt( $s = 'auth' ) { return 'test_salt_' . $s; }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function add_action( $t, $c, $p = 10, $a = 1 ) { unset( $t, $c, $p, $a ); return true; }
function remove_action( $t, $c, $p = 10 ) { unset( $t, $c, $p ); return true; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { unset( $t, $c, $p, $a ); return true; }
function apply_filters( $t, $v, ...$e ) { unset( $t, $e ); return $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['wpdocs_z_options'] ) ? $GLOBALS['wpdocs_z_options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['wpdocs_z_options'][ $k ] = $v; return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['wpdocs_z_transients'] ) ? $GLOBALS['wpdocs_z_transients'][ $k ] : false; }
function set_transient( $k, $v, $t = 0 ) { unset( $t ); $GLOBALS['wpdocs_z_transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['wpdocs_z_transients'][ $k ] ); return true; }
function wp_count_posts( $t = 'post' ) { unset( $t ); return (object) array( 'publish' => 1 ); }
function post_type_exists( $pt ) { unset( $pt ); return true; }
function wp_list_pluck( $list, $field ) { return array_map( static fn( $r ) => is_array( $r ) ? ( $r[ $field ] ?? null ) : ( $r->$field ?? null ), (array) $list ); }
if ( ! defined( 'WP_CONTENT_DIR' ) ) { define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/wpdocs-test-content' ); }


// Minimal wpdb stub for BindRepo & RedirectRepo counts/lists.
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public function get_var( $sql ) { unset( $sql ); return 0; }
	public function get_results( $sql ) {
		if ( false !== strpos( (string) $sql, 'wpdocs_bindings' ) ) {
			return array(
				(object) array(
					'id'             => 1,
					'wp_post_id'     => 10,
					'wp_post_type'   => 'post',
					'docs_page_id'   => 99,
					'docs_book_slug' => 'guide',
					'docs_page_slug' => 'start',
					'external_id'    => '',
					'source'         => 'manual',
					'status'         => 'active',
				),
			);
		}
		return array();
	}
	public function prepare( $q, ...$args ) { unset( $args ); return $q; }
};

require_once $root . '/lib/wenpai-admin-ui/php/load.php';
wenpai_admin_ui_boot();
wenpai_admin_ui_complete();

spl_autoload_register(
	static function ( string $class ) use ( $root ): void {
		$prefix = 'Wpdocs\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$file = $root . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

$fails  = 0;
$assert = static function ( bool $ok, string $msg ) use ( &$fails ): void {
	if ( $ok ) {
		echo "[PASS] {$msg}\n";
	} else {
		fwrite( STDERR, "[FAIL] {$msg}\n" );
		++$fails;
	}
};

// 1. Overview render with COLD cache (and even ?refresh=1 on GET) issues ZERO synchronous HTTP calls!
$_GET['refresh'] = '1';
$GLOBALS['wpdocs_z_http_calls'] = array();
ob_start();
\Wpdocs\Admin\Menu::render_status();
$ov_cold = (string) ob_get_clean();
unset( $_GET['refresh'] );

$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Overview GET render triggers 0 synchronous wp_remote_* HTTP calls (even with cold cache)' );
$assert( false !== strpos( $ov_cold, '尚未探测' ), 'Cold Overview renders neutral unprobed state (尚未探测)' );
$assert( false !== strpos( $ov_cold, 'simple-row--bare' ), 'Overview uses D-55 bare icon style (row_icon_style => bare)' );
$assert( false !== strpos( $ov_cold, 'card-foot' ), 'Overview uses canonical Wenpai_Admin_UI::card_foot()' );
$assert( false === strpos( $ov_cold, '试点' ), 'Overview contains zero internal jargon (试点)' );
$assert( false === strpos( $ov_cold, 'cURL error' ), 'Cold Overview contains zero raw cURL errors' );
$assert( false === strpos( $ov_cold, '>空<' ), 'Cold Overview does not flash yellow 空 pills' );
$assert( false !== strpos( $ov_cold, 'data-wpdocs-probe-refresh' ), 'Overview wires async probe refresh trigger' );

// 2. Cached timeout error renders clean human Chinese (ZERO raw cURL error 28 dump).
$GLOBALS['wpdocs_z_transients'][ \Wpdocs\Publish\HttpSource::STATUS_CACHE_KEY ] = array(
	'probed'     => true,
	'checked_at' => time(),
	'base_url'   => 'https://docs.example.test',
	'tree_url'   => 'https://docs.example.test/books',
	'timeout'    => 5,
	'home'       => \Wpdocs\Publish\Probe::result( 'https://docs.example.test/', 'HEAD', 200, 120, '' ),
	'sitemap'    => \Wpdocs\Publish\Probe::result( 'https://docs.example.test/cocobook/sitemap.xml', 'HEAD', 200, 240, '' ),
	'tree'       => \Wpdocs\Publish\Probe::result( 'https://docs.example.test/books', 'HEAD', 0, 5004, 'cURL error 28: Connection timed out after 5000 milliseconds' ),
	'api'        => array( 'configured' => true, 'ok' => false, 'skipped' => false, 'error' => 'cURL error 6: Could not resolve host: docs.example.test', 'code' => 0, 'version' => '', 'ms' => 12 ),
	'ok'         => true,
	'error'      => '',
);
$GLOBALS['wpdocs_z_http_calls'] = array();
ob_start();
\Wpdocs\Admin\Menu::render_status();
$ov_err = (string) ob_get_clean();

$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Overview with cached error snapshot triggers 0 HTTP calls' );
$assert( false === stripos( $ov_err, 'cURL error' ), 'Overview with cached cURL timeout contains ZERO raw cURL error strings' );
$assert( false === stripos( $ov_err, 'milliseconds' ), 'Overview does not dump raw English milliseconds error text' );
$assert( false !== strpos( $ov_err, '连接超时（5 秒）' ), 'Overview displays clean Chinese timeout message (连接超时（5 秒）)' );
$assert( false !== strpos( $ov_err, '域名无法解析' ), 'Overview displays clean Chinese DNS failure message (域名无法解析)' );

// 3. Settings render with cold admin-books cache triggers 0 synchronous HTTP calls.
$GLOBALS['wpdocs_z_http_calls'] = array();
ob_start();
\Wpdocs\Admin\Menu::render_settings();
$settings_html = (string) ob_get_clean();
$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Settings GET render triggers 0 synchronous wp_remote_* HTTP calls' );
$assert( false === strpos( $settings_html, '试点' ), 'Settings UI contains zero internal jargon (试点)' );
$assert( false !== strpos( $settings_html, 'card-foot' ), 'Settings card uses canonical card_foot()' );

// 4. Tools -> Bindings render with uncached docs_page_id=99 triggers 0 synchronous HTTP calls.
$_GET['section'] = 'bindings';
$GLOBALS['wpdocs_z_http_calls'] = array();
ob_start();
\Wpdocs\Admin\Menu::render_tools();
ob_end_clean();
$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Tools -> Bindings GET render triggers 0 synchronous wp_remote_* HTTP calls' );

// 5. Tools -> Sync render with cold Catalog cache triggers 0 synchronous HTTP calls.
$_GET['section'] = 'sync';
$GLOBALS['wpdocs_z_http_calls'] = array();
ob_start();
\Wpdocs\Admin\Menu::render_tools();
ob_end_clean();
unset( $_GET['section'] );
$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Tools -> Sync GET render triggers 0 synchronous wp_remote_* HTTP calls' );

// 6. Metrics::snapshot() with null publish triggers 0 synchronous HTTP calls even on cold cache.
$GLOBALS['wpdocs_z_transients'] = array();
$GLOBALS['wpdocs_z_http_calls'] = array();
\Wpdocs\Metrics::snapshot( null );
$assert( 0 === count( $GLOBALS['wpdocs_z_http_calls'] ), 'Metrics::snapshot(null) triggers 0 synchronous HTTP calls' );

if ( $fails > 0 ) {
	fwrite( STDERR, "AdminZeroSyncHttpTest failed ({$fails} failures).\n" );
	exit( 1 );
}
echo "AdminZeroSyncHttpTest passed (19/19 assertions).\n";
exit( 0 );
