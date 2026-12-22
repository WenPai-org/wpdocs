<?php
/**
 * Standalone WordPress runtime stubs for `tests/unit-wpdocs-multisite-cache.php`.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$wpdocs_tmp_root = sys_get_temp_dir() . '/wpdocs-ms-cache-test-' . uniqid( '', true );
$wpdocs_content  = $wpdocs_tmp_root . '/wp-content';
mkdir( $wpdocs_content, 0755, true );

define( 'ABSPATH', $wpdocs_tmp_root . '/' );
define( 'WP_CONTENT_DIR', $wpdocs_content );
define( 'WPDOCS_VERSION', '0.4.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['wpdocs_ut_multisite']  = false;
$GLOBALS['wpdocs_ut_blog_id']    = 1;
$GLOBALS['wpdocs_ut_can_manage'] = false;
$GLOBALS['wpdocs_ut_options']    = array();
$GLOBALS['wpdocs_ut_transients'] = array();
$GLOBALS['wpdocs_ut_actions']    = array();
$GLOBALS['wpdocs_ut_filters']    = array();
$GLOBALS['wpdocs_ut_categories'] = array();
$GLOBALS['wpdocs_ut_abilities']  = array();
$GLOBALS['wpdocs_ut_bindings']   = array();

class WP_Error {
	public string $code;
	public string $message;
	/** @var mixed */
	public $data;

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

class WP_Post {
	public int $ID              = 0;
	public string $post_name    = '';
	public string $post_status  = 'publish';
	public string $post_type    = 'post';
	public string $post_content = '';
}

final class WpdocsMultisiteTestWpdb {
	public string $prefix = 'wp_';

	public function prepare( string $query, ...$args ): string {
		$out = $query;
		foreach ( $args as $arg ) {
			if ( false !== strpos( $out, '%d' ) ) {
				$out = (string) preg_replace( '/%d/', (string) (int) $arg, $out, 1 );
			} elseif ( false !== strpos( $out, '%s' ) ) {
				$out = (string) preg_replace( '/%s/', "'" . (string) $arg . "'", $out, 1 );
			}
		}
		return $out;
	}

	/** @return string|int */
	public function get_var( string $sql ) {
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $sql, $m ) ) {
			return $m[1];
		}
		$bid  = (int) $GLOBALS['wpdocs_ut_blog_id'];
		$rows = $GLOBALS['wpdocs_ut_bindings'][ $bid ] ?? array();
		if ( false !== strpos( $sql, 'wpdocs_redirects' ) ) {
			return 0;
		}
		if ( preg_match( "/WHERE status = '([^']+)'/", $sql, $m ) ) {
			$n = 0;
			foreach ( $rows as $r ) {
				if ( ( $r['status'] ?? '' ) === $m[1] ) {
					++$n;
				}
			}
			return $n;
		}
		return count( $rows );
	}
}

$GLOBALS['wpdb'] = new WpdocsMultisiteTestWpdb();

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}
function is_multisite(): bool {
	return (bool) $GLOBALS['wpdocs_ut_multisite'];
}
function get_current_blog_id(): int {
	return (int) $GLOBALS['wpdocs_ut_blog_id'];
}
function switch_to_blog( int $new_blog_id ): bool {
	$GLOBALS['wpdocs_ut_blog_id'] = $new_blog_id;
	$GLOBALS['wpdb']->prefix      = 1 === $new_blog_id ? 'wp_' : 'wp_' . $new_blog_id . '_';
	return true;
}
function current_user_can( string $cap ): bool {
	return 'manage_options' === $cap && ! empty( $GLOBALS['wpdocs_ut_can_manage'] );
}
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}
function trailingslashit( string $v ): string {
	return rtrim( $v, '/\\' ) . '/';
}
function untrailingslashit( string $v ): string {
	return rtrim( $v, '/\\' );
}
function esc_url_raw( string $url ): string {
	return trim( $url );
}
function sanitize_key( string $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}
function sanitize_title( string $title ): string {
	return strtolower( trim( $title ) );
}
function absint( $val ): int {
	return abs( (int) $val );
}
function wp_salt( string $scheme = 'auth' ): string {
	return 'unit-test-shared-network-salt-' . $scheme;
}
function wp_generate_password( int $len = 12, bool $special = true ): string {
	unset( $special );
	return substr( bin2hex( random_bytes( max( 4, $len ) ) ), 0, $len );
}
function wp_json_encode( $data, int $flags = 0 ) {
	return json_encode( $data, $flags );
}
function wp_mkdir_p( string $target ): bool {
	return is_dir( $target ) || mkdir( $target, 0755, true );
}
function wp_delete_file( string $file ): void {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}
function get_option( string $name, $default = false ) {
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	return $GLOBALS['wpdocs_ut_options'][ $bid ][ $name ] ?? $default;
}
function update_option( string $name, $value, $autoload = null ): bool {
	unset( $autoload );
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	$GLOBALS['wpdocs_ut_options'][ $bid ][ $name ] = $value;
	return true;
}
function delete_option( string $name ): bool {
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	unset( $GLOBALS['wpdocs_ut_options'][ $bid ][ $name ] );
	return true;
}
function get_transient( string $name ) {
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	return $GLOBALS['wpdocs_ut_transients'][ $bid ][ $name ] ?? false;
}
function set_transient( string $name, $val, int $exp = 0 ): bool {
	unset( $exp );
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	$GLOBALS['wpdocs_ut_transients'][ $bid ][ $name ] = $val;
	return true;
}
function delete_transient( string $name ): bool {
	$bid = $GLOBALS['wpdocs_ut_multisite'] ? (int) $GLOBALS['wpdocs_ut_blog_id'] : 1;
	unset( $GLOBALS['wpdocs_ut_transients'][ $bid ][ $name ] );
	return true;
}
function wp_next_scheduled( string $hook ) {
	unset( $hook );
	return false;
}
function wp_schedule_single_event( int $ts, string $hook ): bool {
	unset( $ts, $hook );
	return true;
}
function add_action( string $hook, $cb, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['wpdocs_ut_actions'][ $hook ][] = array(
		'cb'            => $cb,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}
function add_filter( string $hook, $cb, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['wpdocs_ut_filters'][ $hook ][] = array(
		'cb'            => $cb,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}
function apply_filters( string $hook, $value, ...$args ) {
	foreach ( $GLOBALS['wpdocs_ut_filters'][ $hook ] ?? array() as $row ) {
		$slice = array_slice( $args, 0, max( 0, (int) $row['accepted_args'] - 1 ) );
		$value = ( $row['cb'] )( $value, ...$slice );
	}
	return $value;
}
function wp_has_ability_category( string $slug ): bool {
	return isset( $GLOBALS['wpdocs_ut_categories'][ $slug ] );
}
function wp_register_ability_category( string $slug, array $args ): array {
	$GLOBALS['wpdocs_ut_categories'][ $slug ] = $args;
	return $args;
}
function wp_has_ability( string $name ): bool {
	return isset( $GLOBALS['wpdocs_ut_abilities'][ $name ] );
}
function wp_register_ability( string $name, array $args ): array {
	$GLOBALS['wpdocs_ut_abilities'][ $name ] = $args;
	return $args;
}

require_once __DIR__ . '/../src/Compat/Legacy.php';
require_once __DIR__ . '/../src/Cache.php';
require_once __DIR__ . '/../src/Settings.php';
require_once __DIR__ . '/../src/Client.php';
require_once __DIR__ . '/../src/Catalog.php';
require_once __DIR__ . '/../src/Frontend.php';
require_once __DIR__ . '/../src/Bind/Repository.php';
require_once __DIR__ . '/../src/Redirect/Repository.php';
require_once __DIR__ . '/../src/Abilities.php';
require_once __DIR__ . '/../src/Core.php';

$fails = 0;

/**
 * @param mixed $got
 * @param mixed $want
 */
function wpdocs_ms_expect( string $label, $got, $want ): void {
	global $fails;
	if ( $got !== $want ) {
		fwrite( STDERR, "FAIL {$label}: got " . var_export( $got, true ) . ' want ' . var_export( $want, true ) . "\n" );
		++$fails;
		return;
	}
	echo "ok {$label}\n";
}
