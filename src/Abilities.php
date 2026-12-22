<?php
/**
 * WordPress 6.9+ Core Abilities API & WPBee Connect read-only `wpdocs/status` registration.
 *
 * Registers `wpdocs/status` directly with `wp_register_ability()` when available
 * and exposes the identical normalized definition on `wpbee_connect_external_tools`
 * without requiring `mcp-adapter`.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Redirect\Repository as RedirectRepo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/Cache.php';
require_once __DIR__ . '/EcoServices.php';

final class Abilities {

	public const CATEGORY_SLUG = 'wpdocs';
	public const ABILITY_NAME  = 'wpdocs/status';
	public const FILTER_WPBEE  = 'wpbee_connect_external_tools';

	/** @var string[] Generic WP core post types excluded from dedicated doc CPT counts. */
	private const GENERIC_POST_TYPES = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item' );

	/** @var string[] Allowed non-sensitive sync state result labels. */
	private const SAFE_SYNC_RESULTS = array( 'unchanged', 'changed', 'manual', 'error', '' );

	/** @var bool */
	private static bool $registered = false;

	/**
	 * Attach Core Abilities API and WPBee Connect filter hooks (idempotent).
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ), 20 );
		}

		if ( function_exists( 'add_filter' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai WPBee Connect contract.
			add_filter( self::FILTER_WPBEE, array( self::class, 'filter_wpbee_external_tools' ) );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai WPBee Connect Core Abilities bridge filter.
			add_filter( 'wpbee_connect_abilities_bridge_namespaces', array( self::class, 'filter_wpbee_bridge_namespaces' ) );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress 6.9+ Core Abilities API filter.
			add_filter( 'wp_ability_validate_input', array( self::class, 'allow_missing_optional_input' ), 10, 3 );
		}
	}

	/**
	 * Reset hook guard for isolated unit tests.
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Register the `wpdocs` ability category on WordPress 6.9+.
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY_SLUG ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( '文派文档', 'wpdocs' ),
				'description' => __( '文派文档（wpdocs）文档源配置、多站点缓存隔离与同步状态只读诊断工具。', 'wpdocs' ),
			)
		);
	}

	/**
	 * Register `wpdocs/status` with WordPress 6.9+ Core Abilities API.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		foreach ( self::get_tool_definitions() as $name => $tool ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}

			wp_register_ability(
				$name,
				array(
					'label'               => $tool['label'],
					'description'         => $tool['description'],
					'category'            => self::CATEGORY_SLUG,
					'input_schema'        => $tool['input_schema'],
					'output_schema'       => $tool['output_schema'],
					'permission_callback' => $tool['permission_callback'],
					'execute_callback'    => $tool['execute_callback'],
					'meta'                => array(
						'annotations'  => $tool['annotations'],
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array( 'public' => true ),
					),
				)
			);
		}
	}

	/**
	 * Expose `wpdocs/status` keyed by tool name on `wpbee_connect_external_tools`.
	 *
	 * @param mixed $tools Existing external tools map.
	 * @return array<string,array<string,mixed>>
	 */
	public static function filter_wpbee_external_tools( $tools ): array {
		if ( ! is_array( $tools ) ) {
			$tools = array();
		}

		$existing = array();
		foreach ( $tools as $key => $entry ) {
			if ( is_string( $key ) && '' !== $key ) {
				$existing[ $key ] = true;
			}
			if ( is_array( $entry ) && ! empty( $entry['name'] ) ) {
				$existing[ (string) $entry['name'] ] = true;
			}
		}

		foreach ( self::get_tool_definitions() as $name => $tool ) {
			if ( isset( $existing[ $name ] ) ) {
				continue;
			}
			$tools[ $name ] = $tool;
		}

		return $tools;
	}

	/**
	 * Include `wpdocs` in WPBee Connect Core Abilities bridge namespace whitelist.
	 *
	 * @param mixed $namespaces Existing allowed namespaces.
	 * @return string[]
	 */
	public static function filter_wpbee_bridge_namespaces( $namespaces ): array {
		$list = is_array( $namespaces ) ? $namespaces : array();
		if ( ! in_array( self::CATEGORY_SLUG, $list, true ) ) {
			$list[] = self::CATEGORY_SLUG;
		}
		return array_values( $list );
	}

	/**
	 * Allow null input for Core Abilities whose input schema has no required properties.
	 *
	 * @param true|\WP_Error $validity Core validation result.
	 * @param mixed          $input    Ability input payload.
	 * @param string         $name     Ability name.
	 * @return true|\WP_Error
	 */
	public static function allow_missing_optional_input( $validity, $input, $name ) {
		if ( true === $validity || null !== $input ) {
			return $validity;
		}
		$defs = self::get_tool_definitions();
		$key  = (string) $name;
		if ( isset( $defs[ $key ] ) && empty( $defs[ $key ]['input_schema']['required'] ) ) {
			return true;
		}
		return $validity;
	}

	/**
	 * Normalized tool definitions shared by Core Abilities API and WPBee Connect.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_tool_definitions(): array {
		return array(
			self::ABILITY_NAME => array(
				'label'               => __( '查看文派文档状态与缓存隔离诊断', 'wpdocs' ),
				'description'         => __( '只读返回当前站点已配置文档源数量与类型（脱敏无 API Token）、多站点缓存隔离状态、当前缓存目录状态及文档同步条数。', 'wpdocs' ),
				'category'            => self::CATEGORY_SLUG,
				'annotations'         => array(
					'readonly'         => true,
					'destructive'      => false,
					'idempotent'       => true,
					'requires_confirm' => false,
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( self::class, 'permission_manage_options' ),
				'execute_callback'    => array( self::class, 'execute_status' ),
				'clear_cache'         => false,
			),
		);
	}

	/**
	 * Strict boolean capability gate requiring `manage_options`.
	 *
	 * @param mixed $input Optional input payload.
	 */
	public static function permission_manage_options( $input = array() ): bool {
		unset( $input );
		return function_exists( 'current_user_can' ) && true === (bool) current_user_can( 'manage_options' );
	}

	/**
	 * Execute `wpdocs/status` (read-only, zero network, zero disk mutation, zero token leak).
	 *
	 * @param mixed $input Optional input payload.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function execute_status( $input = array() ) {
		if ( ! self::permission_manage_options( $input ) ) {
			return new \WP_Error(
				'wpdocs_forbidden',
				__( '当前用户缺少 manage_options 权限。', 'wpdocs' ),
				array( 'status' => 403 )
			);
		}

		$cache        = Cache::stats();
		$content_mode = Settings::content_mode();
		$rollout_mode = Settings::mode();

		$base_url        = self::redact_url( Settings::base_url() );
		$coco_token_set  = '' !== Settings::token_pair();
		$coco_configured = '' !== $base_url && $coco_token_set;
		$coco_webhook    = '' !== trim( (string) Settings::get( 'refresh_secret' ) );
		$selected_books  = Settings::books();

		$forgejo_url   = self::redact_url( (string) Settings::get( 'git_forgejo_url' ) );
		$git_token_set = '' !== trim( (string) Settings::get( 'git_forgejo_token' ) );
		$git_webhook   = '' !== trim( (string) Settings::get( 'git_webhook_secret' ) );
		$local_dir_set = '' !== trim( (string) Settings::get( 'git_base_directory' ) );

		$git_repos        = array();
		$git_synced_repos = 0;
		$last_git_publish = 0;
		foreach ( Settings::git_repositories() as $repo ) {
			if ( ! is_array( $repo ) ) {
				continue;
			}
			$owner = self::clean_slug_token( (string) ( $repo['username'] ?? '' ) );
			$name  = self::clean_slug_token( (string) ( $repo['repository'] ?? '' ) );
			if ( '' === $owner || '' === $name ) {
				continue;
			}
			$branch       = self::clean_slug_token( (string) ( $repo['branch'] ?? 'main' ) );
			$post_type    = sanitize_key( (string) ( $repo['post_type'] ?? 'post' ) );
			$last_publish = max( 0, (int) ( $repo['last_publish'] ?? 0 ) );
			if ( $last_publish > 0 ) {
				++$git_synced_repos;
				$last_git_publish = max( $last_git_publish, $last_publish );
			}
			$git_repos[] = array(
				'repository'   => $owner . '/' . $name,
				'branch'       => '' !== $branch ? $branch : 'main',
				'post_type'    => '' !== $post_type ? $post_type : 'post',
				'last_publish' => $last_publish,
			);
		}

		$git_configured = count( $git_repos ) > 0 || $local_dir_set;

		$configured_types = array();
		if ( $coco_configured ) {
			$configured_types[] = Settings::CONTENT_COCOBOOK;
		}
		if ( $git_configured ) {
			$configured_types[] = Settings::CONTENT_GIT;
		}
		$configured_sources_count = ( $coco_configured ? 1 : 0 ) + count( $git_repos ) + ( $local_dir_set ? 1 : 0 );

		$catalog_books        = 0;
		$catalog_pages        = 0;
		$catalog_mapped_posts = 0;
		$catalog_built_at     = '';
		if ( $cache['exists'] ) {
			$cat_hit = Client::peek( 'catalog_v1' );
			if ( is_array( $cat_hit ) && isset( $cat_hit['d'] ) && is_array( $cat_hit['d'] ) ) {
				$cat_data             = $cat_hit['d'];
				$catalog_books        = isset( $cat_data['books'] ) && is_array( $cat_data['books'] ) ? count( $cat_data['books'] ) : 0;
				$catalog_pages        = isset( $cat_data['pages'] ) && is_array( $cat_data['pages'] ) ? count( $cat_data['pages'] ) : 0;
				$catalog_mapped_posts = isset( $cat_data['by_wp_id'] ) && is_array( $cat_data['by_wp_id'] ) ? count( $cat_data['by_wp_id'] ) : 0;
				$raw_built            = isset( $cat_data['built'] ) ? (string) $cat_data['built'] : '';
				if ( 1 === preg_match( '/^[0-9T:\-+Z.]{10,40}$/', $raw_built ) ) {
					$catalog_built_at = $raw_built;
				}
			}
		}

		$bindings_total  = 0;
		$bindings_active = 0;
		$redirects_total = 0;
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			try {
				if ( class_exists( BindRepo::class ) ) {
					$bindings_total  = max( 0, (int) BindRepo::count() );
					$bindings_active = max( 0, (int) BindRepo::count( 'active' ) );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
			try {
				if ( class_exists( RedirectRepo::class ) ) {
					$redirects_total = max( 0, (int) RedirectRepo::count() );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		$cpt_published = self::count_dedicated_cpt_docs();
		$synced_docs   = max( $bindings_active, $catalog_pages, $cpt_published );

		$state       = class_exists( Core::class ) ? Core::state() : array( 'checked' => 0, 'changed' => 0, 'result' => '' );
		$raw_result  = (string) ( $state['result'] ?? '' );
		$safe_result = in_array( $raw_result, self::SAFE_SYNC_RESULTS, true ) ? $raw_result : 'unknown';
		$health      = Client::health();

		$kit_info  = function_exists( 'wenpai_admin_ui_info' ) ? wenpai_admin_ui_info() : array();
		$core_info = function_exists( 'wenpai_plugin_core_info' ) ? wenpai_plugin_core_info() : array();

		return array(
			'plugin_version'            => defined( 'WPDOCS_VERSION' ) ? (string) WPDOCS_VERSION : '',
			'kit_version'               => isset( $kit_info['version'] ) ? (string) $kit_info['version'] : '',
			'core_version'              => isset( $core_info['version'] ) ? (string) $core_info['version'] : '',
			'updater_via_plugincore'    => class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ),
			'eco_services'              => EcoServices::states(),
			'is_multisite'              => $cache['is_multisite'],
			'blog_id'                   => $cache['blog_id'],
			'multisite_cache_isolated'  => $cache['multisite_isolated'],
			'content_mode'              => $content_mode,
			'rollout_mode'              => $rollout_mode,
			'configured_sources_count'  => $configured_sources_count,
			'configured_source_types'   => $configured_types,
			'sources'                   => array(
				'cocobook' => array(
					'type'                 => Settings::CONTENT_COCOBOOK,
					'configured'           => $coco_configured,
					'active'               => Settings::CONTENT_COCOBOOK === $content_mode && Settings::MODE_OFF !== $rollout_mode && $coco_configured,
					'base_url'             => $base_url,
					'token_configured'     => $coco_token_set,
					'webhook_configured'   => $coco_webhook,
					'selected_books_count' => count( $selected_books ),
				),
				'git'      => array(
					'type'                       => Settings::CONTENT_GIT,
					'configured'                 => $git_configured,
					'active'                     => Settings::CONTENT_GIT === $content_mode && $git_configured,
					'forgejo_url'                => $forgejo_url,
					'token_configured'           => $git_token_set,
					'webhook_configured'         => $git_webhook,
					'local_directory_configured' => $local_dir_set,
					'repository_count'           => count( $git_repos ),
					'repositories'               => $git_repos,
				),
			),
			'cache'                     => array(
				'relative_dir'       => $cache['relative_dir'],
				'scope'              => $cache['scope'],
				'multisite_isolated' => $cache['multisite_isolated'],
				'exists'             => $cache['exists'],
				'writable'           => $cache['writable'],
				'entry_count'        => $cache['entry_count'],
				'fresh_count'        => $cache['fresh_count'],
				'stale_count'        => $cache['stale_count'],
				'page_cache_count'   => $cache['page_cache_count'],
				'catalog_cached'     => $cache['catalog_cached'],
				'total_bytes'        => $cache['total_bytes'],
			),
			'synced_docs_count'         => $synced_docs,
			'sync'                      => array(
				'synced_docs_count'    => $synced_docs,
				'bindings_total'       => $bindings_total,
				'bindings_active'      => $bindings_active,
				'redirects_total'      => $redirects_total,
				'catalog_books'        => $catalog_books,
				'catalog_pages'        => $catalog_pages,
				'catalog_mapped_posts' => $catalog_mapped_posts,
				'catalog_built_at'     => $catalog_built_at,
				'cached_page_bodies'   => $cache['page_cache_count'],
				'dedicated_cpt_docs'   => $cpt_published,
				'git_synced_repos'     => $git_synced_repos,
				'last_git_publish_at'  => $last_git_publish,
				'last_checked_at'      => (int) ( $state['checked'] ?? 0 ),
				'last_changed_at'      => (int) ( $state['changed'] ?? 0 ),
				'last_result'          => $safe_result,
				'api_down'             => ! empty( $health['down'] ),
				'last_ok_at'           => (int) ( $health['ok_at'] ?? 0 ),
			),
		);
	}

	/**
	 * Strip userinfo, query parameters, and fragments from a configured URL so
	 * embedded credentials or query tokens can never leak in status output.
	 */
	private static function redact_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		$host = (string) $parts['host'];
		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$path = isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
		return $scheme . '://' . $host . $port . $path;
	}

	/**
	 * Allow only safe identifier characters in repository owner/name/branch labels.
	 */
	private static function clean_slug_token( string $raw ): string {
		return (string) preg_replace( '/[^A-Za-z0-9._\-]/', '', trim( $raw ) );
	}

	/**
	 * Count published posts in dedicated documentation CPTs (when configured).
	 */
	private static function count_dedicated_cpt_docs(): int {
		if ( ! function_exists( 'wp_count_posts' ) ) {
			return 0;
		}
		$total = 0;
		foreach ( Settings::post_types() as $pt ) {
			if ( in_array( $pt, self::GENERIC_POST_TYPES, true ) ) {
				continue;
			}
			if ( function_exists( 'post_type_exists' ) && ! post_type_exists( $pt ) ) {
				continue;
			}
			$counts = wp_count_posts( $pt );
			if ( is_object( $counts ) && isset( $counts->publish ) ) {
				$total += max( 0, (int) $counts->publish );
			}
		}
		return $total;
	}
}
