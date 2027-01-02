<?php
/**
 * Bootstrap.
 *
 * @package Wpdocs
 */

namespace Wpdocs;

use Wpdocs\Admin\Menu;
use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Compat\Legacy;
use Wpdocs\Redirect\Listener;
use Wpdocs\Redirect\Repository as RedirectRepo;
use Wpdocs\Rest\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/** @var bool */
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Legacy::register_aliases();
		MultisiteStore::register_hooks();
		Telemetry::init();
		if ( defined( 'WPINC' ) && function_exists( 'add_action' ) && function_exists( 'did_action' ) && ! did_action( 'init' ) ) {
			add_action( 'init', array( Telemetry::class, 'register_suite' ), 5 );
		} else {
			Telemetry::register_suite();
		}
		Updater::register_default();
		Core::init();
		Listener::register();
		\Wpdocs\Git\Bootstrap::maybe_boot();
		\Wpdocs\Demo\DemoCliCommand::register();
		add_action( 'admin_init', array( RedirectRepo::class, 'install' ) );
		add_action( 'admin_init', array( BindRepo::class, 'install' ) );
		add_action( 'wp_initialize_site', array( self::class, 'on_initialize_site' ), 20 );
		add_action( 'rest_api_init', array( Controller::class, 'register' ) );
		if ( is_admin() ) {
			Menu::register();
			\Wpdocs\Admin\MultisiteUI::register();
		}
	}

	/**
	 * Provision tables on newly created Multisite subsites when network-activated.
	 *
	 * @param object|int $new_site WP_Site instance or numeric blog ID.
	 */
	public static function on_initialize_site( $new_site ): void {
		if ( ! defined( 'WPDOCS_FILE' ) || ! function_exists( 'is_plugin_active_for_network' ) || ! function_exists( 'plugin_basename' ) ) {
			return;
		}
		if ( ! is_plugin_active_for_network( plugin_basename( WPDOCS_FILE ) ) ) {
			return;
		}
		$blog_id = is_object( $new_site ) && isset( $new_site->blog_id ) ? (int) $new_site->blog_id : (int) $new_site;
		if ( $blog_id <= 0 || ! function_exists( 'switch_to_blog' ) || ! function_exists( 'restore_current_blog' ) ) {
			return;
		}
		switch_to_blog( $blog_id );
		try {
			self::activate_single_site();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Activate plugin for the current site or across all Multisite subsites.
	 *
	 * @param bool $network_wide Whether activated network-wide on Multisite.
	 */
	public static function activate( bool $network_wide = false ): void {
		if (
			$network_wide
			&& function_exists( 'is_multisite' )
			&& is_multisite()
			&& function_exists( 'get_sites' )
			&& function_exists( 'switch_to_blog' )
			&& function_exists( 'restore_current_blog' )
		) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			if ( is_array( $site_ids ) && ! empty( $site_ids ) ) {
				foreach ( $site_ids as $site_id ) {
					switch_to_blog( (int) $site_id );
					try {
						self::activate_single_site();
					} finally {
						restore_current_blog();
					}
				}
				return;
			}
		}

		self::activate_single_site();
	}

	/**
	 * Deactivate plugin for the current site or across all Multisite subsites.
	 *
	 * @param bool $network_wide Whether deactivated network-wide on Multisite.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if (
			$network_wide
			&& function_exists( 'is_multisite' )
			&& is_multisite()
			&& function_exists( 'get_sites' )
			&& function_exists( 'switch_to_blog' )
			&& function_exists( 'restore_current_blog' )
		) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			if ( is_array( $site_ids ) && ! empty( $site_ids ) ) {
				foreach ( $site_ids as $site_id ) {
					switch_to_blog( (int) $site_id );
					try {
						self::deactivate_single_site();
					} finally {
						restore_current_blog();
					}
				}
				return;
			}
		}

		self::deactivate_single_site();
	}

	private static function activate_single_site(): void {
		RedirectRepo::install( true );
		BindRepo::install( true );
		Core::ensure_schedule();
		flush_rewrite_rules( false );
	}

	private static function deactivate_single_site(): void {
		Core::unschedule();
		flush_rewrite_rules( false );
	}
}
