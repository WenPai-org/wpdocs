<?php
/**
 * Unit tests for Publish\HttpSource (WordPress Safe HTTP API, zero raw curl_init).
 *
 * @package Wpdocs
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPDOCS_VERSION', '0.4.0' );

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;

		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}
	}
}

$GLOBALS['wpdocs_http_calls']     = array();
$GLOBALS['wpdocs_http_responses'] = array();

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_safe_remote_head' ) ) {
	function wp_safe_remote_head( string $url, array $args = array() ) {
		$GLOBALS['wpdocs_http_calls'][] = array(
			'fn'   => 'wp_safe_remote_head',
			'url'  => $url,
			'args' => $args,
		);
		if ( array_key_exists( $url, $GLOBALS['wpdocs_http_responses'] ) ) {
			$resp = $GLOBALS['wpdocs_http_responses'][ $url ];
			if ( $resp instanceof Throwable ) {
				throw $resp;
			}
			return $resp;
		}
		return array( 'response' => array( 'code' => 200 ) );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ): int {
		return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : 0;
	}
}

require_once dirname( __DIR__ ) . '/src/Publish/Probe.php';
require_once dirname( __DIR__ ) . '/src/Publish/HttpSource.php';

use Wpdocs\Publish\HttpSource;
use Wpdocs\Publish\Probe;

$fails = 0;
$expect = static function ( string $label, $actual, $expected ) use ( &$fails ): void {
	if ( $actual !== $expected ) {
		fwrite( STDERR, "FAIL {$label}: got " . var_export( $actual, true ) . " expected " . var_export( $expected, true ) . PHP_EOL );
		++$fails;
	}
};

// 1. Static source guard: zero raw curl_init / curl_multi_* calls in HttpSource.php.
$src = (string) file_get_contents( dirname( __DIR__ ) . '/src/Publish/HttpSource.php' );
$expect( 'no curl_init', false === strpos( $src, 'curl_init' ), true );
$expect( 'no curl_multi', false === strpos( $src, 'curl_multi_' ), true );
$expect( 'uses wp_safe_remote_head', false !== strpos( $src, 'wp_safe_remote_head' ), true );

// 2. probe_many handles success, WP_Error, thrown exception, and empty skipped URL.
$GLOBALS['wpdocs_http_calls']     = array();
$GLOBALS['wpdocs_http_responses'] = array(
	'https://docs.example.com/'                     => array( 'response' => array( 'code' => 200 ) ),
	'https://docs.example.com/cocobook/sitemap.xml' => new WP_Error( 'http_request_failed', 'Blocked private IP redirect' ),
	'https://docs.example.com/books'                => new RuntimeException( 'transport boom' ),
);

$rows = HttpSource::probe_many(
	array(
		'home'    => 'https://docs.example.com/',
		'sitemap' => 'https://docs.example.com/cocobook/sitemap.xml',
		'tree'    => 'https://docs.example.com/books',
		'empty'   => '   ',
	)
);

$expect( '3 HTTP calls issued', count( $GLOBALS['wpdocs_http_calls'] ), 3 );
$expect( 'uses wp_safe_remote_head fn', $GLOBALS['wpdocs_http_calls'][0]['fn'], 'wp_safe_remote_head' );
$expect( 'timeout preserved', $GLOBALS['wpdocs_http_calls'][0]['args']['timeout'], Probe::TIMEOUT_SEC );
$expect( 'redirection preserved', $GLOBALS['wpdocs_http_calls'][0]['args']['redirection'], 2 );
$expect( 'reject_unsafe_urls enabled', $GLOBALS['wpdocs_http_calls'][0]['args']['reject_unsafe_urls'], true );
$expect( 'user-agent preserved', $GLOBALS['wpdocs_http_calls'][0]['args']['user-agent'], 'Wpdocs/0.4.0' );

$expect( 'home ok', $rows['home']['ok'], true );
$expect( 'home code 200', $rows['home']['code'], 200 );
$expect( 'sitemap WP_Error code 0', $rows['sitemap']['code'], 0 );
$expect( 'sitemap WP_Error message', $rows['sitemap']['error'], 'Blocked private IP redirect' );
$expect( 'tree Throwable code 0', $rows['tree']['code'], 0 );
$expect( 'tree Throwable message', $rows['tree']['error'], 'transport boom' );
$expect( 'empty skipped', $rows['empty']['skipped'], true );

if ( $fails > 0 ) {
	fwrite( STDERR, "FAILED {$fails}" . PHP_EOL );
	exit( 1 );
}
echo 'PASS' . PHP_EOL;
exit( 0 );
