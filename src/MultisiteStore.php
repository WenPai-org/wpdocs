<?php
/**
 * Multisite M2 (MODE_SITE_ONLY) storage adapter for WPDocs (MULTISITE-STD-2026-20).
 *
 * Each subsite owns isolated document source settings, bindings, redirects,
 * remote credentials, and disk cache; site deletion cleans all per-site keys.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

use WenPai\PluginCore\Storage\MultisiteOptionStore;
use Wpdocs\Compat\Legacy;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class MultisiteStore {

	public const PROFILE               = 'M2';
	public const HIDE_SUBSITE_MENU_KEY = 'wenpai_core_hide_subsite_menu_wpdocs';

	/**
	 * Additional per-site options removed when a subsite is deleted.
	 *
	 * @var array<int, string>
	 */
	public const SITE_CLEANUP_OPTIONS = array(
		'wpdocs_state',
		'wpdocs_log',
		'wpdocs_health',
		'wpdocs_metrics_v1',
		'wpdocs_404',
		'wpdocs_404_imported',
		'wpdocs_bindings_db',
		'wpdocs_redirects_db',
		'wpdocs_eco_services',
		'wenpai_eco_services_wpdocs',
		'wpdocs_telemetry_opt_in',
		'wpdocs_telemetry_last_sent',
		'_wpdocs_demo_backup',
		'_wpdocs_demo_state',
	);

	/**
	 * Secret fields stripped unconditionally from config exports.
	 *
	 * @var array<int, string>
	 */
	public const SECRET_KEYS = array(
		'token_id',
		'token_secret',
		'refresh_secret',
		'git_token',
		'git_webhook_secret',
	);

	/** @var MultisiteOptionStore|null */
	private static ?MultisiteOptionStore $instance = null;

	/** @var bool */
	private static bool $hooks_registered = false;

	/**
	 * Ensure bundled WenPai Plugin Core autoloader is active.
	 */
	public static function ensure_core_loaded(): void {
		if ( class_exists( MultisiteOptionStore::class ) ) {
			return;
		}
		$loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $loader ) ) {
			require_once $loader;
		}
		if ( ! class_exists( MultisiteOptionStore::class ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
	}

	/**
	 * Map wp-config.php override constants for WPDocs settings keys.
	 *
	 * @return array<string, string>
	 */
	public static function constant_map(): array {
		$git_host = ( ! defined( 'WPDOCS_GIT_HOST_URL' ) && defined( 'WPDOCS_GIT_FORGEJO_URL' ) )
			? 'WPDOCS_GIT_FORGEJO_URL'
			: 'WPDOCS_GIT_HOST_URL';
		$git_tok  = ( ! defined( 'WPDOCS_GIT_TOKEN' ) && defined( 'WPDOCS_GIT_FORGEJO_TOKEN' ) )
			? 'WPDOCS_GIT_FORGEJO_TOKEN'
			: 'WPDOCS_GIT_TOKEN';

		return array(
			'base_url'           => 'WPDOCS_BASE_URL',
			'token_id'           => 'WPDOCS_TOKEN_ID',
			'token_secret'       => 'WPDOCS_TOKEN_SECRET',
			'refresh_secret'     => 'WPDOCS_REFRESH_SECRET',
			'git_provider'       => 'WPDOCS_GIT_PROVIDER',
			'git_host_url'       => $git_host,
			'git_token'          => $git_tok,
			'git_webhook_secret' => 'WPDOCS_GIT_WEBHOOK_SECRET',
		);
	}

	/**
	 * Return shared M2 (`MODE_SITE_ONLY`) MultisiteOptionStore singleton.
	 */
	public static function store( bool $fresh = false ): ?MultisiteOptionStore {
		self::ensure_core_loaded();
		if ( ! class_exists( MultisiteOptionStore::class ) ) {
			return null;
		}
		if ( $fresh || null === self::$instance ) {
			self::$instance = new MultisiteOptionStore(
				'wpdocs',
				Settings::OPTION,
				MultisiteOptionStore::MODE_SITE_ONLY,
				array(
					'defaults'     => Settings::defaults(),
					'constant_map' => self::constant_map(),
					'autoload'     => false,
				)
			);
			$GLOBALS['wpdocs_ms_store'] = self::$instance;
		}
		return self::$instance;
	}

	/**
	 * Reset cached singleton and hook guard (for unit tests).
	 */
	public static function reset(): void {
		self::$instance         = null;
		self::$hooks_registered = false;
		unset( $GLOBALS['wpdocs_ms_store'] );
	}

	/**
	 * Register `wp_delete_site` per-subsite cleanup hook idempotently.
	 */
	public static function register_hooks(): void {
		if ( self::$hooks_registered ) {
			return;
		}
		$store = self::store();
		if ( null === $store ) {
			return;
		}
		self::$hooks_registered = true;
		$store->register_site_delete_cleanup( array( self::class, 'on_site_deleted' ) );
	}

	/**
	 * Clean extra per-site options, isolated disk cache, and custom tables on subsite deletion.
	 */
	public static function on_site_deleted( int $blog_id ): void {
		if ( $blog_id <= 0 ) {
			return;
		}
		$store = self::store();
		if ( null !== $store ) {
			$store->cleanup_deleted_site( $blog_id, self::SITE_CLEANUP_OPTIONS );
		}
		if ( class_exists( Cache::class ) ) {
			Cache::clear( $blog_id );
		}
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'query' ) ) {
			$wpdb   = $GLOBALS['wpdb'];
			$prefix = method_exists( $wpdb, 'get_blog_prefix' )
				? (string) $wpdb->get_blog_prefix( $blog_id )
				: ( isset( $wpdb->base_prefix ) ? (string) $wpdb->base_prefix . $blog_id . '_' : '' );
			if ( '' !== $prefix ) {
				foreach ( array( 'wpdocs_bindings', 'wpdocs_redirects' ) as $tbl ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- literal suffix on blog prefix.
					$wpdb->query( "DROP TABLE IF EXISTS {$prefix}{$tbl}" );
				}
			}
		}
	}

	/**
	 * Read raw site settings array via M2 store with legacy `cocobook_docs_settings` fallback.
	 *
	 * @return array<string, mixed>
	 */
	public static function read_site_raw(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return array();
		}
		$store = self::store();
		if ( null !== $store ) {
			$raw = $store->read_raw( false );
			if ( array() !== $raw ) {
				return $raw;
			}
		}
		$fallback = Legacy::get_option( Settings::OPTION, array() );
		return is_array( $fallback ) ? $fallback : array();
	}

	/**
	 * Inspect per-field value, provenance (`constant` | `site` | `default`), and readonly flag.
	 *
	 * @return array<string, array{value: mixed, source: string, readonly: bool}>
	 */
	public static function inspect_fields(): array {
		$store = self::store();
		return null !== $store ? $store->inspect_fields() : array();
	}

	/**
	 * Whether subsite admin menu should be hidden for the current user (Super Admins remain visible).
	 */
	public static function should_hide_subsite_menu(): bool {
		$store = self::store();
		return null !== $store && $store->should_hide_subsite_menu();
	}

	/**
	 * Raw network flag for hiding subsite admin menus.
	 */
	public static function is_subsite_menu_hidden(): bool {
		$store = self::store();
		return null !== $store && $store->is_subsite_menu_hidden();
	}

	/**
	 * Update subsite menu visibility policy (Super Admin only).
	 *
	 * @return bool|\WP_Error
	 */
	public static function set_subsite_menu_hidden( bool $hidden ) {
		$store = self::store();
		if ( null === $store ) {
			return false;
		}
		return $store->set_subsite_menu_hidden( $hidden );
	}

	/**
	 * Export schema-whitelisted subsite settings with all credentials stripped.
	 *
	 * @return array<string, mixed>
	 */
	public static function export_config(): array {
		$store = self::store();
		if ( null === $store ) {
			return array();
		}
		return $store->export_config( false, array(), self::SECRET_KEYS );
	}
}
