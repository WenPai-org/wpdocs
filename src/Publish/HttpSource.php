<?php
/**
 * Read-only diagnostics against docs host / publish tree.
 *
 * HEAD only; never stores response bodies or Markdown in options.
 * Probe failures are recorded on the status envelope and do not throw.
 *
 * @package Wpdocs
 */

namespace Wpdocs\Publish;

use Wpdocs\Compat\Legacy;
use Wpdocs\Settings;
use Wpdocs\Http\BookStackClient;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HttpSource {

	/** Transient holding last probe envelope (not body content). */
	public const STATUS_CACHE_KEY = 'wpdocs_publish_status_v1';

	/** Seconds. Admin open should hit cache; 「重新探测」forces fresh. */
	public const STATUS_CACHE_TTL = 1800;

	public static function base_url(): string {
		return Settings::base_url();
	}

	/**
	 * Publish-tree HEAD target. Empty string skips the tree probe.
	 *
	 * Override: WPDOCS_TREE_URL, then wpdocs_settings.tree_url.
	 * Missing override → {base_url}/books.
	 */
	public static function tree_url(): string {
		$constant = ( defined( 'WPDOCS_TREE_URL' ) ) ? (string) WPDOCS_TREE_URL : '';
		$setting  = null;
		$s        = Legacy::get_option( 'wpdocs_settings', array() );
		if ( is_array( $s ) && array_key_exists( 'tree_url', $s ) ) {
			$setting = (string) $s['tree_url'];
		}
		return Probe::resolve_tree_url( self::base_url(), $constant, $setting );
	}

	/**
	 * Drop cached publish status (settings save / explicit refresh).
	 */
	public static function bust_status_cache(): void {
		delete_transient( self::STATUS_CACHE_KEY );
	}

	/**
	 * GET /status `publish` object. Never throws; never writes options.
	 *
	 * @param bool $fresh When true, skip transient and re-probe.
	 * @return array<string,mixed>
	 */
	/**
	 * Read-only cached status snapshot for admin page renders.
	 * Strictly issues ZERO synchronous HTTP requests; returns a neutral
	 * unprobed envelope when no transient snapshot exists yet.
	 *
	 * @return array<string,mixed>
	 */
	public static function cached_status(): array {
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( self::STATUS_CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['home'] ) && is_array( $cached['home'] ) ) {
				if ( ! array_key_exists( 'probed', $cached ) ) {
					$cached['probed'] = true;
				}
				return $cached;
			}
		}
		return Probe::unprobed_status( self::base_url(), self::tree_url(), Settings::is_configured() );
	}

	public static function status( bool $fresh = false ): array {
		if ( ! $fresh && function_exists( 'get_transient' ) ) {
			$cached = get_transient( self::STATUS_CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['home'] ) && is_array( $cached['home'] ) ) {
				if ( ! array_key_exists( 'probed', $cached ) ) {
					$cached['probed'] = true;
				}
				return $cached;
			}
		}

		try {
			$base = self::base_url();
			$tree = self::tree_url();
			$urls = array(
				'home'    => Probe::join_url( $base, '/' ),
				'sitemap' => Probe::sitemap_url( $base ),
				'tree'    => $tree,
			);
			$rows = self::probe_many( $urls );
			$payload = Probe::status_payload(
				$base,
				$tree,
				$rows['home'],
				$rows['sitemap'],
				$rows['tree']
			);
			// Optional Token API ping (skipped when WPDOCS_TOKEN_* absent).
			$payload['api'] = BookStackClient::health_row(
				BookStackClient::from_config(
					array(
						'base_url' => $base,
						'timeout'  => Probe::TIMEOUT_SEC,
					)
				)
			);
			$payload['probed']     = true;
			$payload['checked_at'] = time();
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::STATUS_CACHE_KEY, $payload, self::STATUS_CACHE_TTL );
			}
			return $payload;
		} catch ( Throwable $e ) {
			return Probe::failed_status( $e->getMessage() );
		}
	}

	/**
	 * Probe multiple URLs via WordPress HTTP API (respects WP_HTTP_PROXY and SSRF redirect validation).
	 *
	 * @param array<string,string> $urls Keyed URL map (empty string -> skipped row).
	 * @return array<string,array{url:string,method:string,code:int,ms:int,error:string,ok:bool,skipped:bool}>
	 */
	public static function probe_many( array $urls ): array {
		$out = array();
		foreach ( $urls as $key => $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				$out[ $key ] = Probe::skipped( '' );
				continue;
			}
			$out[ $key ] = self::probe( $url );
		}
		return $out;
	}

	/**
	 * HEAD probe via WordPress safe HTTP API (inherits WP_HTTP_PROXY & blocks unsafe SSRF redirects).
	 * Empty URL is skipped. Transport errors become code=0.
	 *
	 * @param string $url Target URL.
	 * @return array{url:string,method:string,code:int,ms:int,error:string,ok:bool,skipped:bool}
	 */
	public static function probe( string $url ): array {
		$url = trim( $url );
		if ( '' === $url ) {
			return Probe::skipped( '' );
		}

		$args = array(
			'timeout'            => Probe::TIMEOUT_SEC,
			'redirection'        => 2,
			'reject_unsafe_urls' => true,
			'user-agent'         => 'Wpdocs/' . ( defined( 'WPDOCS_VERSION' ) ? WPDOCS_VERSION : '0' ),
		);

		$t0 = microtime( true );
		try {
			if ( function_exists( 'wp_safe_remote_head' ) ) {
				$r = wp_safe_remote_head( $url, $args );
			} elseif ( function_exists( 'wp_safe_remote_request' ) ) {
				$r = wp_safe_remote_request( $url, array_merge( $args, array( 'method' => Probe::METHOD ) ) );
			} else {
				$r = wp_remote_head( $url, $args );
			}
		} catch ( Throwable $e ) {
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			return Probe::result( $url, Probe::METHOD, 0, $ms, $e->getMessage() );
		}

		$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $r ) ) {
			return Probe::result( $url, Probe::METHOD, 0, $ms, $r->get_error_message() );
		}

		return Probe::result(
			$url,
			Probe::METHOD,
			(int) wp_remote_retrieve_response_code( $r ),
			$ms,
			''
		);
	}
}
