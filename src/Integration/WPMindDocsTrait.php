<?php
/**
 * Document collection, visibility, and settings helpers for WPMind integration.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Integration;

use Wpdocs\Admin\Menu;
use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Catalog;
use Wpdocs\Client;
use Wpdocs\Frontend;
use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPMindDocsTrait {

	/**
	 * Collect published WPDocs entries formatted for llms.txt.
	 *
	 * @param int $limit Max items to return.
	 * @return array<int,array{title:string,url:string,desc:string}>
	 */
	private static function collect_llms_items( int $limit ): array {
		$posts = self::collect_published_doc_posts( $limit );
		$items = array();

		foreach ( $posts as $post ) {
			if ( count( $items ) >= $limit ) {
				break;
			}
			if ( self::is_post_noai( $post ) ) {
				continue;
			}
			$title = function_exists( 'get_the_title' )
				? (string) get_the_title( $post )
				: (string) ( $post->post_title ?? '' );
			$url   = function_exists( 'get_permalink' )
				? (string) get_permalink( $post )
				: '';

			$excerpt = self::extract_post_summary( $post );
			$item    = self::format_llms_item( $title, $url, $excerpt );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Collect unique published documentation posts across WPDocs sources.
	 *
	 * Never initiates blocking remote HTTP calls.
	 *
	 * @param int $limit Max posts to collect.
	 * @return array<int,object>
	 */
	private static function collect_published_doc_posts( int $limit ): array {
		$collected = array();

		$add_post = static function ( $post ) use ( &$collected, $limit ): void {
			if ( count( $collected ) >= $limit ) {
				return;
			}
			if ( ! is_object( $post ) || empty( $post->ID ) ) {
				return;
			}
			$id = (int) $post->ID;
			if ( $id < 1 || isset( $collected[ $id ] ) ) {
				return;
			}
			if ( 'publish' !== (string) ( $post->post_status ?? '' ) ) {
				return;
			}
			if ( self::is_post_noai( $post ) ) {
				return;
			}
			$collected[ $id ] = $post;
		};

		// 1. Active bindings from wpdocs_bindings table.
		if ( function_exists( 'get_post' ) && self::bindings_available() ) {
			try {
				$rows = BindRepo::list( min( 500, $limit * 2 ) );
				foreach ( is_array( $rows ) ? $rows : array() as $row ) {
					if ( count( $collected ) >= $limit ) {
						break;
					}
					if ( 'active' !== (string) ( $row->status ?? '' ) ) {
						continue;
					}
					$pid = (int) ( $row->wp_post_id ?? 0 );
					if ( $pid > 0 ) {
						$add_post( get_post( $pid ) );
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		// 2. Cached CocoBook catalog links (file cache peek only: zero network).
		if ( count( $collected ) < $limit && function_exists( 'get_post' ) && class_exists( Client::class ) && self::settings_configured() ) {
			try {
				$cached = Client::peek( 'catalog_v1' );
				$by_id  = is_array( $cached ) && isset( $cached['d']['by_wp_id'] ) && is_array( $cached['d']['by_wp_id'] )
					? $cached['d']['by_wp_id']
					: array();
				foreach ( array_keys( $by_id ) as $wp_id ) {
					if ( count( $collected ) >= $limit ) {
						break;
					}
					$wp_id = (int) $wp_id;
					if ( $wp_id > 0 && ! isset( $collected[ $wp_id ] ) ) {
						$add_post( get_post( $wp_id ) );
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		// 3. Dedicated doc post types (configured CPTs other than generic post/page).
		if ( count( $collected ) < $limit && function_exists( 'get_posts' ) ) {
			$dedicated = self::dedicated_doc_post_types();
			if ( ! empty( $dedicated ) ) {
				$cpt_posts = get_posts(
					array(
						'post_type'      => $dedicated,
						'post_status'    => 'publish',
						'posts_per_page' => $limit,
						'orderby'        => 'modified',
						'order'          => 'DESC',
						'no_found_rows'  => true,
					)
				);
				foreach ( is_array( $cpt_posts ) ? $cpt_posts : array() as $post ) {
					$add_post( $post );
				}
			}
		}

		// 4. Posts explicitly marked by WPDocs / Git it Write post meta.
		if ( count( $collected ) < $limit && function_exists( 'get_posts' ) ) {
			$meta_query = array( 'relation' => 'OR' );
			foreach ( self::DOC_MARKER_META_KEYS as $meta_key ) {
				$meta_query[] = array(
					'key'     => $meta_key,
					'value'   => '',
					'compare' => '!=',
				);
			}
			$marked_posts = get_posts(
				array(
					'post_type'      => self::queryable_post_types(),
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
					'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
			foreach ( is_array( $marked_posts ) ? $marked_posts : array() as $post ) {
				$add_post( $post );
			}
		}

		return array_values( $collected );
	}

	/**
	 * Lightweight count of docs currently managed/exportable by WPDocs.
	 */
	private static function doc_count(): int {
		$count = 0;

		if ( self::bindings_available() ) {
			try {
				$count = max( $count, BindRepo::count( 'active' ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		if ( function_exists( 'wp_count_posts' ) ) {
			$cpt_total = 0;
			foreach ( self::dedicated_doc_post_types() as $pt ) {
				if ( function_exists( 'post_type_exists' ) && ! post_type_exists( $pt ) ) {
					continue;
				}
				$counts = wp_count_posts( $pt );
				if ( is_object( $counts ) && isset( $counts->publish ) ) {
					$cpt_total += (int) $counts->publish;
				}
			}
			$count = max( $count, $cpt_total );
		}

		if ( 0 === $count && class_exists( Client::class ) && self::settings_configured() ) {
			try {
				$cached = Client::peek( 'catalog_v1' );
				if ( is_array( $cached ) && isset( $cached['d']['by_wp_id'] ) && is_array( $cached['d']['by_wp_id'] ) ) {
					$count = count( $cached['d']['by_wp_id'] );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		if ( 0 === $count && function_exists( 'get_posts' ) ) {
			$count = count( self::collect_published_doc_posts( self::LLMS_MAX_ITEMS ) );
		}

		return $count;
	}

	/**
	 * Extract a concise plain-text summary for a doc post.
	 *
	 * @param object $post Post object.
	 */
	private static function extract_post_summary( object $post ): string {
		$excerpt = isset( $post->post_excerpt ) ? trim( (string) $post->post_excerpt ) : '';
		if ( '' !== $excerpt ) {
			return $excerpt;
		}

		$content = isset( $post->post_content ) ? trim( (string) $post->post_content ) : '';
		if ( '' !== $content ) {
			$content = (string) preg_replace( '/<!--\s*\/?wp:[^>]*-->/s', '', $content );
			return $content;
		}

		// Fallback to cached CocoBook page body if WP post_content is empty (zero network).
		$page_id = self::resolve_cocobook_page_id( $post );
		if ( $page_id > 0 && class_exists( Client::class ) ) {
			try {
				$cached = Client::peek( 'page_' . $page_id );
				if ( is_array( $cached ) && isset( $cached['d'] ) && is_array( $cached['d'] ) ) {
					$body = (string) ( $cached['d']['html'] ?? $cached['d']['markdown'] ?? '' );
					if ( '' !== trim( $body ) ) {
						return $body;
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		if ( function_exists( 'get_the_excerpt' ) ) {
			return (string) get_the_excerpt( $post );
		}

		return '';
	}

	/**
	 * Whether a post is a WPDocs documentation post via post meta or dedicated doc CPT.
	 *
	 * @param object $post Post object.
	 */
	private static function is_marked_doc_post( object $post ): bool {
		$post_id   = (int) ( $post->ID ?? 0 );
		$post_type = (string) ( $post->post_type ?? '' );

		if ( '' !== $post_type && in_array( $post_type, self::dedicated_doc_post_types(), true ) ) {
			return true;
		}

		if ( $post_id > 0 && function_exists( 'get_post_meta' ) ) {
			foreach ( self::DOC_MARKER_META_KEYS as $key ) {
				$val = get_post_meta( $post_id, $key, true );
				if ( is_string( $val ) && '' !== trim( $val ) ) {
					return true;
				}
			}
			if ( Settings::CONTENT_GIT === self::current_content_mode() ) {
				$sha = get_post_meta( $post_id, 'sha', true );
				if ( is_string( $sha ) && '' !== trim( $sha ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Check whether a post is excluded from AI indexing by WPMind GEO flags.
	 *
	 * @param object $post Post object.
	 */
	private static function is_post_noai( object $post ): bool {
		$post_id = (int) ( $post->ID ?? 0 );
		if ( $post_id > 0 && function_exists( 'get_post_meta' ) ) {
			if ( 'noai' === get_post_meta( $post_id, '_wpmind_ai_indexing', true ) ) {
				return true;
			}
			if ( '1' === (string) get_post_meta( $post_id, '_wpmind_ai_noindex', true ) ) {
				return true;
			}
			if ( '1' === (string) get_post_meta( $post_id, '_wpmind_ai_nollm', true ) ) {
				return true;
			}
		}

		if ( function_exists( 'get_option' ) ) {
			$excluded = get_option( 'wpmind_ai_excluded_post_types', array() );
			$pt       = (string) ( $post->post_type ?? '' );
			if ( '' !== $pt && is_array( $excluded ) && in_array( $pt, $excluded, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Configured WPDocs / Git post types excluding generic WordPress types (`post`, `page`).
	 *
	 * @return string[]
	 */
	private static function dedicated_doc_post_types(): array {
		$types = array();
		foreach ( self::configured_post_types() as $pt ) {
			if ( ! in_array( $pt, self::GENERIC_POST_TYPES, true ) ) {
				$types[ $pt ] = $pt;
			}
		}
		return array_values( $types );
	}

	/**
	 * All configured post types WPDocs may query for meta-marked docs.
	 *
	 * @return string[]
	 */
	private static function queryable_post_types(): array {
		$types = self::configured_post_types();
		if ( empty( $types ) ) {
			return array( 'post', 'page' );
		}
		return $types;
	}

	/**
	 * Post types referenced across WPDocs settings and Git repository configs.
	 *
	 * @return string[]
	 */
	private static function configured_post_types(): array {
		if ( ! class_exists( Settings::class ) ) {
			return array();
		}
		$types = array();
		foreach ( Settings::post_types() as $pt ) {
			if ( '' !== $pt ) {
				$types[ $pt ] = $pt;
			}
		}
		$git_default = (string) Settings::get( 'git_default_post_type' );
		if ( '' !== $git_default ) {
			$types[ $git_default ] = $git_default;
		}
		foreach ( Settings::git_repositories() as $repo ) {
			if ( is_array( $repo ) && ! empty( $repo['post_type'] ) && is_string( $repo['post_type'] ) ) {
				$pt           = $repo['post_type'];
				$types[ $pt ] = $pt;
			}
		}
		return array_values( $types );
	}

	/** Whether wpdocs_bindings queries can safely run. */
	private static function bindings_available(): bool {
		return isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && class_exists( BindRepo::class );
	}

	/** Safe wrapper for Settings::is_configured(). */
	private static function settings_configured(): bool {
		return class_exists( Settings::class ) && Settings::is_configured();
	}

	/** Safe wrapper for Settings::content_mode(). */
	private static function current_content_mode(): string {
		return class_exists( Settings::class ) ? Settings::content_mode() : Settings::CONTENT_COCOBOOK;
	}

	/** Safe wrapper for Menu::url(). */
	private static function settings_url(): string {
		if ( class_exists( Menu::class ) && function_exists( 'admin_url' ) ) {
			return Menu::url();
		}
		return '';
	}
}
