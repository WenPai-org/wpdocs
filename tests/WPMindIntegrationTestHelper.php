<?php
/**
 * WPMind integration unit tests (no WordPress bootstrap, no WPMind installed).
 *
 *   php tests/WPMindIntegrationTest.php
 *
 * @package Wpdocs
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}
if ( ! defined( 'WPDOCS_VERSION' ) ) {
	define( 'WPDOCS_VERSION', '0.4.0' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

// Lightweight WordPress stubs for standalone test execution.
$GLOBALS['wpdocs_test_filters']    = array();
$GLOBALS['wpdocs_test_options']    = array();
$GLOBALS['wpdocs_test_posts']      = array();
$GLOBALS['wpdocs_test_post_meta']  = array();
$GLOBALS['wpdocs_test_bindings']   = array();
$GLOBALS['wpdocs_test_post_types'] = array();

if ( ! class_exists( 'WP_Post', false ) ) {
	class WP_Post {
		public int $ID             = 0;
		public string $post_title  = '';
		public string $post_name   = '';
		public string $post_status = 'publish';
		public string $post_type   = 'post';
		public string $post_excerpt = '';
		public string $post_content = '';

		/** @param array<string,mixed> $data */
		public function __construct( array $data = array() ) {
			foreach ( $data as $k => $v ) {
				$this->$k = $v;
			}
		}
	}
}

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		public string $code;
		public string $message;

		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['wpdocs_test_filters'][ $hook ][] = array(
		'callback'      => $callback,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}

function apply_filters( string $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpdocs_test_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpdocs_test_filters'][ $hook ] as $item ) {
		$cb    = $item['callback'];
		$slice = array_slice( $args, 0, max( 0, (int) $item['accepted_args'] - 1 ) );
		$value = $cb( $value, ...$slice );
	}
	return $value;
}

function get_option( string $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpdocs_test_options'] )
		? $GLOBALS['wpdocs_test_options'][ $name ]
		: $default;
}

function sanitize_key( $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function untrailingslashit( $value ): string {
	return rtrim( (string) $value, '/\\' );
}

function esc_url_raw( $url ): string {
	return (string) $url;
}

function absint( $v ): int {
	return abs( (int) $v );
}

function admin_url( string $path = '' ): string {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}

function add_query_arg( array $args, string $base ): string {
	return $base . '?' . http_build_query( $args );
}

function get_post( $post = null ) {
	if ( $post instanceof WP_Post ) {
		return $post;
	}
	$id = (int) $post;
	return $GLOBALS['wpdocs_test_posts'][ $id ] ?? null;
}

function get_the_title( $post ): string {
	$p = get_post( $post );
	return $p instanceof WP_Post ? $p->post_title : '';
}

function get_permalink( $post ): string {
	$p = get_post( $post );
	if ( ! $p instanceof WP_Post ) {
		return '';
	}
	$slug = '' !== $p->post_name ? $p->post_name : 'post-' . $p->ID;
	return 'https://example.test/docs/' . $slug . '/';
}

function get_the_excerpt( $post ): string {
	$p = get_post( $post );
	return $p instanceof WP_Post ? $p->post_excerpt : '';
}

function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
	$meta = $GLOBALS['wpdocs_test_post_meta'][ $post_id ] ?? array();
	if ( '' === $key ) {
		return $meta;
	}
	if ( ! array_key_exists( $key, $meta ) ) {
		return $single ? '' : array();
	}
	return $single ? $meta[ $key ] : array( $meta[ $key ] );
}

function post_type_exists( string $pt ): bool {
	return in_array( $pt, $GLOBALS['wpdocs_test_post_types'], true );
}

function wp_count_posts( string $type = 'post' ): object {
	$publish = 0;
	foreach ( $GLOBALS['wpdocs_test_posts'] as $p ) {
		if ( $p->post_type === $type && 'publish' === $p->post_status ) {
			++$publish;
		}
	}
	return (object) array( 'publish' => $publish );
}

/**
 * Minimal get_posts() stub supporting post_type, post_status, posts_per_page, meta_query (OR != '').
 *
 * @param array<string,mixed> $args
 * @return WP_Post[]
 */
function get_posts( array $args = array() ): array {
	$types  = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
	$status = (string) ( $args['post_status'] ?? 'publish' );
	$limit  = (int) ( $args['posts_per_page'] ?? 50 );
	$mq     = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
	$out    = array();

	foreach ( $GLOBALS['wpdocs_test_posts'] as $post ) {
		if ( ! in_array( 'any', $types, true ) && ! in_array( $post->post_type, $types, true ) ) {
			continue;
		}
		if ( $post->post_status !== $status ) {
			continue;
		}
		if ( ! empty( $mq ) ) {
			$matched = false;
			foreach ( $mq as $clause ) {
				if ( ! is_array( $clause ) || empty( $clause['key'] ) ) {
					continue;
				}
				$val = get_post_meta( $post->ID, (string) $clause['key'], true );
				if ( is_string( $val ) && '' !== $val ) {
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				continue;
			}
		}
		$out[] = $post;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/**
 * Minimal wpdb stub for Bind\Repository::list / find_by_post / count.
 */
final class WpdocsTestWpdb {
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

	/** @return object|null */
	public function get_row( string $sql ) {
		if ( preg_match( '/WHERE wp_post_id = (\d+)/', $sql, $m ) ) {
			$pid = (int) $m[1];
			foreach ( $GLOBALS['wpdocs_test_bindings'] as $row ) {
				if ( (int) $row->wp_post_id === $pid ) {
					return $row;
				}
			}
		}
		return null;
	}

	/** @return object[] */
	public function get_results( string $sql ): array {
		$rows = array_values( $GLOBALS['wpdocs_test_bindings'] );
		if ( preg_match( '/LIMIT (\d+)/', $sql, $m ) ) {
			$rows = array_slice( $rows, 0, (int) $m[1] );
		}
		return $rows;
	}

	/** @return string|int */
	public function get_var( string $sql ) {
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $sql, $m ) ) {
			return $m[1];
		}
		if ( preg_match( "/WHERE status = '([^']+)'/", $sql, $m ) ) {
			$status = $m[1];
			$n      = 0;
			foreach ( $GLOBALS['wpdocs_test_bindings'] as $row ) {
				if ( (string) ( $row->status ?? '' ) === $status ) {
					++$n;
				}
			}
			return $n;
		}
		return count( $GLOBALS['wpdocs_test_bindings'] );
	}
}

$GLOBALS['wpdb'] = new WpdocsTestWpdb();

require_once __DIR__ . '/../src/Compat/Legacy.php';
require_once __DIR__ . '/../src/Settings.php';
require_once __DIR__ . '/../src/Bind/Repository.php';
require_once __DIR__ . '/../src/Admin/Menu.php';
require_once __DIR__ . '/../src/Integration/WPMind.php';

use Wpdocs\Integration\WPMind;

$fails = 0;

/**
 * @param mixed $got
 * @param mixed $want
 */
function wpdocs_wm_expect( string $label, $got, $want ): void {
	global $fails;
	if ( $got !== $want ) {
		fwrite( STDERR, "FAIL {$label}: got " . var_export( $got, true ) . ' want ' . var_export( $want, true ) . "\n" );
		++$fails;
		return;
	}
	echo "ok {$label}\n";
}

function wpdocs_wm_expect_true( string $label, bool $cond ): void {
	wpdocs_wm_expect( $label, $cond, true );
}
