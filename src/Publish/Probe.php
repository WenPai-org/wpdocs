<?php
/**
 * Pure URL / status-shape helpers for Publish diagnostics (no HTTP, no options).
 *
 * @package Wpdocs
 */

namespace Wpdocs\Publish;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Probe {

	/** HTTP method for all docs/tree probes. Never GET a body. */
	public const METHOD = 'HEAD';

	/** Seconds. Short so GET /status cannot stall the admin; sitemap often ~2s. */
	public const TIMEOUT_SEC = 5;

	/** Sitemap path relative to docs base_url. */
	public const SITEMAP_PATH = '/cocobook/sitemap.xml';

	/** Default publish-tree path (BookStack catalog) when no override is set. */
	public const TREE_PATH = '/books';

	/**
	 * Join a docs base URL with a path. Empty base yields ''.
	 */
	public static function join_url( string $base, string $path ): string {
		$base = rtrim( trim( $base ), '/' );
		if ( '' === $base ) {
			return '';
		}
		$path = trim( $path );
		if ( '' === $path || '/' === $path ) {
			return $base . '/';
		}
		return $base . '/' . ltrim( $path, '/' );
	}

	public static function sitemap_url( string $base ): string {
		return self::join_url( $base, self::SITEMAP_PATH );
	}

	public static function default_tree_url( string $base ): string {
		return self::join_url( $base, self::TREE_PATH );
	}

	/**
	 * Resolve the publish-tree HEAD target.
	 *
	 * Constant wins. A provided setting (including '') overrides the default:
	 * empty string skips the probe. Null setting means "key absent" → default.
	 *
	 * @param string      $base           Docs base_url.
	 * @param string      $from_constant  WPDOCS_TREE_URL or ''.
	 * @param string|null $from_setting   wpdocs_settings.tree_url, or null if unset.
	 */
	public static function resolve_tree_url( string $base, string $from_constant, ?string $from_setting ): string {
		$from_constant = trim( $from_constant );
		if ( '' !== $from_constant ) {
			return rtrim( $from_constant, '/' );
		}
		if ( null !== $from_setting ) {
			$from_setting = trim( $from_setting );
			return '' === $from_setting ? '' : rtrim( $from_setting, '/' );
		}
		return self::default_tree_url( $base );
	}

	public static function is_ok_code( int $code ): bool {
		return $code >= 200 && $code < 300;
	}

	/**
	 * One probe row. Never includes body / markdown / content.
	 *
	 * @return array{url:string,method:string,code:int,ms:int,error:string,ok:bool,skipped:bool}
	 */
	public static function result( string $url, string $method, int $code, int $ms, string $error, bool $skipped = false ): array {
		return array(
			'url'     => $url,
			'method'  => $method,
			'code'    => $code,
			'ms'      => $ms,
			'error'   => $error,
			'ok'      => ( ! $skipped && self::is_ok_code( $code ) ),
			'skipped' => $skipped,
		);
	}

	/**
	 * @return array{url:string,method:string,code:int,ms:int,error:string,ok:bool,skipped:bool}
	 */
	public static function skipped( string $url ): array {
		return self::result( $url, self::METHOD, 0, 0, '', true );
	}

	/**
	 * GET /status `publish` object. `ok` follows home only.
	 *
	 * @param array<string,mixed> $home
	 * @param array<string,mixed> $sitemap
	 * @param array<string,mixed> $tree
	 * @return array<string,mixed>
	 */
	public static function status_payload( string $base_url, string $tree_url, array $home, array $sitemap, array $tree, string $error = '' ): array {
		return array(
			'base_url' => $base_url,
			'tree_url' => $tree_url,
			'timeout'  => self::TIMEOUT_SEC,
			'home'     => $home,
			'sitemap'  => $sitemap,
			'tree'     => $tree,
			'ok'       => (bool) ( $home['ok'] ?? false ),
			'error'    => $error,
		);
	}

	/**
	 * Envelope used when the HTTP layer throws; no request is issued.
	 *
	 * @return array<string,mixed>
	 */
	public static function failed_status( string $error ): array {
		$skip = self::skipped( '' );
		return self::status_payload( '', '', $skip, $skip, $skip, $error );
	}

	/**
	 * Neutral zero-HTTP status snapshot used on admin render before any probe has run.
	 *
	 * @return array<string,mixed>
	 */
	public static function unprobed_status( string $base_url, string $tree_url, bool $api_configured = false ): array {
		$payload               = self::status_payload(
			$base_url,
			$tree_url,
			self::skipped( self::join_url( $base_url, '/' ) ),
			self::skipped( self::sitemap_url( $base_url ) ),
			self::skipped( $tree_url )
		);
		$payload['probed']     = false;
		$payload['checked_at'] = 0;
		$payload['api']        = array(
			'configured' => $api_configured,
			'ok'         => false,
			'skipped'    => true,
			'error'      => '',
			'code'       => 0,
			'version'    => '',
			'ms'         => 0,
		);
		return $payload;
	}

	/**
	 * Sanitize raw transport / cURL / HTTP errors into concise human Chinese for admin UI.
	 */
	public static function human_error( string $raw, int $code = 0, int $timeout = self::TIMEOUT_SEC ): string {
		$msg   = trim( $raw );
		$lower = strtolower( $msg );
		if ( '' !== $msg ) {
			if ( str_contains( $lower, 'timed out' ) || str_contains( $lower, 'timeout' ) || str_contains( $lower, 'curl error 28' ) ) {
				return sprintf( '连接超时（%d 秒）', max( 1, $timeout ) );
			}
			if ( str_contains( $lower, 'could not resolve' ) || str_contains( $lower, 'curl error 6' ) ) {
				return '域名无法解析';
			}
			if ( str_contains( $lower, 'failed to connect' ) || str_contains( $lower, 'connection refused' ) || str_contains( $lower, 'curl error 7' ) ) {
				return '无法连接目标主机';
			}
			if ( str_contains( $lower, 'ssl' ) || str_contains( $lower, 'certificate' ) || str_contains( $lower, 'curl error 60' ) || str_contains( $lower, 'curl error 51' ) ) {
				return 'SSL 证书校验失败';
			}
			if ( str_contains( $lower, 'blocked' ) || str_contains( $lower, 'unsafe' ) || str_contains( $lower, 'valid url' ) ) {
				return '地址不可访问';
			}
			if ( 'auth' === $lower || 401 === $code || 403 === $code ) {
				return '接口鉴权失败';
			}
			if ( 'not_found' === $lower || 404 === $code ) {
				return '路径不存在';
			}
			if ( 'rate_limited' === $lower || 429 === $code ) {
				return '请求过于频繁';
			}
			if ( 'bad_json' === $lower ) {
				return '接口返回异常';
			}
			if ( str_contains( $lower, 'curl error' ) || str_contains( $lower, 'http_request_failed' ) || 'http_error' === $lower ) {
				return '网络请求失败';
			}
		}
		if ( $code >= 500 ) {
			return sprintf( '文档站服务异常（HTTP %d）', $code );
		}
		if ( $code >= 400 ) {
			return sprintf( '接口返回异常（HTTP %d）', $code );
		}
		return '连接异常';
	}
}
