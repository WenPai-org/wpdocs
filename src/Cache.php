<?php
/**
 * Centralized file cache directory & Multisite blog_id isolation helper.
 *
 * Single-site (`! is_multisite()`): `WP_CONTENT_DIR/cache/wpdocs/`
 * Multisite (`is_multisite()`):     `WP_CONTENT_DIR/cache/wpdocs/site-{blog_id}/`
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( __NAMESPACE__ . '\\Cache', false ) ) {
	return;
}

final class Cache {

	public const ROOT_SUBDIR = 'cache/wpdocs';

	/**
	 * Whether WordPress is running in Multisite mode.
	 */
	public static function is_multisite(): bool {
		return function_exists( 'is_multisite' ) && true === (bool) is_multisite();
	}

	/**
	 * Resolve effective blog ID (defaults to active blog ID, minimum 1).
	 *
	 * @param int|null $blog_id Explicit blog ID or null for current blog.
	 */
	public static function resolve_blog_id( ?int $blog_id = null ): int {
		if ( null !== $blog_id && $blog_id > 0 ) {
			return $blog_id;
		}
		if ( function_exists( 'get_current_blog_id' ) ) {
			$current = (int) get_current_blog_id();
			if ( $current > 0 ) {
				return $current;
			}
		}
		return 1;
	}

	/**
	 * Scope identifier for per-site in-memory & disk cache keys.
	 *
	 * @param int|null $blog_id Optional target blog ID.
	 */
	public static function scope_key( ?int $blog_id = null ): string {
		if ( ! self::is_multisite() ) {
			return 'single';
		}
		return 'site-' . self::resolve_blog_id( $blog_id );
	}

	/**
	 * Shared root cache directory (`WP_CONTENT_DIR/cache/wpdocs/`).
	 */
	public static function base_dir(): string {
		$content_dir = defined( 'WP_CONTENT_DIR' ) ? (string) WP_CONTENT_DIR : ( (string) ABSPATH . 'wp-content' );
		return self::slash( $content_dir ) . self::ROOT_SUBDIR . '/';
	}

	/**
	 * Relative cache directory path under `WP_CONTENT_DIR` (safe for diagnostics).
	 *
	 * @param int|null $blog_id Optional target blog ID.
	 */
	public static function relative_dir( ?int $blog_id = null ): string {
		if ( ! self::is_multisite() ) {
			return self::ROOT_SUBDIR . '/';
		}
		return self::ROOT_SUBDIR . '/site-' . self::resolve_blog_id( $blog_id ) . '/';
	}

	/**
	 * Active cache directory for current site (or target blog_id in Multisite).
	 *
	 * @param int|null $blog_id Optional target blog ID in Multisite mode.
	 * @param bool     $create  When true, creates the directory and silence index.php on demand.
	 */
	public static function dir( ?int $blog_id = null, bool $create = false ): string {
		$base = self::base_dir();
		$dir  = self::is_multisite()
			? ( $base . 'site-' . self::resolve_blog_id( $blog_id ) . '/' )
			: $base;

		if ( $create ) {
			if ( self::is_multisite() && ! is_dir( $base ) ) {
				self::mkdir_p( $base );
				self::ensure_silence_index( $base );
			}
			if ( ! is_dir( $dir ) ) {
				self::mkdir_p( $dir );
				self::ensure_silence_index( $dir );
			} elseif ( ! is_file( $dir . 'index.php' ) ) {
				self::ensure_silence_index( $dir );
			}
		}

		return $dir;
	}

	/**
	 * Clear cached files for one site (or the single-site root).
	 *
	 * In Multisite mode, strictly deletes only `cache/wpdocs/site-{blog_id}/`
	 * and never affects sibling subsite directories or the parent root.
	 *
	 * @param int|null $blog_id Optional target blog ID in Multisite mode.
	 * @return int Number of cached JSON files removed.
	 */
	public static function clear( ?int $blog_id = null ): int {
		$base  = self::base_dir();
		$is_ms = self::is_multisite();
		$dir   = self::dir( $blog_id, false );

		if ( $is_ms ) {
			$id       = self::resolve_blog_id( $blog_id );
			$expected = $base . 'site-' . $id . '/';
			if ( $dir !== $expected || ! is_dir( $dir ) ) {
				return 0;
			}
		} elseif ( $dir !== $base || ! is_dir( $dir ) ) {
			return 0;
		}

		$json_files = glob( $dir . '*.json' );
		$removed    = is_array( $json_files ) ? count( $json_files ) : 0;

		self::remove_tree( $dir );
		return $removed;
	}

	/**
	 * Read-only inspection of the cache directory for `wpdocs/status` (zero disk writes).
	 *
	 * @param int|null $blog_id Optional target blog ID in Multisite mode.
	 * @return array{
	 *   is_multisite:bool,
	 *   blog_id:int,
	 *   multisite_isolated:bool,
	 *   scope:string,
	 *   relative_dir:string,
	 *   exists:bool,
	 *   writable:bool,
	 *   entry_count:int,
	 *   fresh_count:int,
	 *   stale_count:int,
	 *   page_cache_count:int,
	 *   catalog_cached:bool,
	 *   total_bytes:int
	 * }
	 */
	public static function stats( ?int $blog_id = null ): array {
		$is_ms            = self::is_multisite();
		$resolved_blog_id = self::resolve_blog_id( $blog_id );
		$dir              = self::dir( $blog_id, false );
		$exists           = is_dir( $dir );
		$writable         = self::is_target_writable( $dir );

		$entry_count      = 0;
		$fresh_count      = 0;
		$stale_count      = 0;
		$page_cache_count = 0;
		$catalog_cached   = false;
		$total_bytes      = 0;

		if ( $exists ) {
			$files = glob( $dir . '*.json' );
			foreach ( is_array( $files ) ? $files : array() as $file ) {
				if ( ! is_file( $file ) ) {
					continue;
				}
				++$entry_count;
				$size = filesize( $file );
				if ( is_int( $size ) && $size > 0 ) {
					$total_bytes += $size;
				}
				$name = basename( $file );
				if ( 0 === strncmp( $name, 'page_', 5 ) ) {
					++$page_cache_count;
				}
				if ( 0 === strncmp( $name, 'catalog_v1-', 11 ) ) {
					$catalog_cached = true;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$raw  = is_readable( $file ) ? file_get_contents( $file ) : false;
				$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
				if ( is_array( $data ) && ! empty( $data['s'] ) ) {
					++$stale_count;
				} else {
					++$fresh_count;
				}
			}
		}

		return array(
			'is_multisite'       => $is_ms,
			'blog_id'            => $resolved_blog_id,
			'multisite_isolated' => $is_ms,
			'scope'              => self::scope_key( $blog_id ),
			'relative_dir'       => self::relative_dir( $blog_id ),
			'exists'             => $exists,
			'writable'           => $writable,
			'entry_count'        => $entry_count,
			'fresh_count'        => $fresh_count,
			'stale_count'        => $stale_count,
			'page_cache_count'   => $page_cache_count,
			'catalog_cached'     => $catalog_cached,
			'total_bytes'        => $total_bytes,
		);
	}

	private static function slash( string $path ): string {
		if ( function_exists( 'trailingslashit' ) ) {
			return (string) trailingslashit( $path );
		}
		return rtrim( $path, '/\\' ) . '/';
	}

	private static function mkdir_p( string $dir ): void {
		if ( function_exists( 'wp_mkdir_p' ) ) {
			wp_mkdir_p( $dir );
			return;
		}
		if ( ! is_dir( $dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.PHP.NoSilencedErrors.Discouraged
			@mkdir( $dir, 0755, true );
		}
	}

	private static function ensure_silence_index( string $dir ): void {
		$index = $dir . 'index.php';
		if ( ! is_file( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			@file_put_contents( $index, "<?php // Silence.\n" );
		}
	}

	private static function is_target_writable( string $dir ): bool {
		$probe = rtrim( $dir, '/\\' );
		while ( '' !== $probe && ! is_dir( $probe ) ) {
			$parent = dirname( $probe );
			if ( $parent === $probe ) {
				break;
			}
			$probe = $parent;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		return '' !== $probe && is_dir( $probe ) && is_writable( $probe );
	}

	private static function remove_tree( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $item ) {
			$path = $item->getPathname();
			if ( $item->isDir() && ! $item->isLink() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged
				@rmdir( $path );
			} elseif ( function_exists( 'wp_delete_file' ) && ! $item->isLink() ) {
				wp_delete_file( $path );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged
				@unlink( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged
		@rmdir( $dir );
	}
}
