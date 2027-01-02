<?php
/**
 * Uninstall: remove wpdocs-owned options, tables, cron and file cache.
 *
 * Intentionally keeps `cocobook_docs_*` option aliases (rollback path for the
 * legacy plugin) and `giw_*` options (may belong to standalone Git it Write).
 *
 * @package Wpdocs
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

require_once __DIR__ . '/src/Cache.php';

if ( ! function_exists( 'wpdocs_uninstall_current_site' ) ) {
	/**
	 * Remove wpdocs-owned options, transients, custom tables, cron hooks, and scoped file cache on the active site.
	 *
	 * @param int|null $blog_id Explicit Multisite blog ID for scoped cache directory cleanup.
	 * @return void
	 */
	function wpdocs_uninstall_current_site( ?int $blog_id = null ): void {
		global $wpdb;

		// Options written by Wpdocs\Settings / state / logs / metrics / db versions.
		$options = array(
			'wpdocs_settings',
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
		foreach ( $options as $option ) {
			delete_option( $option );
		}

		// wpdocs_* transients (RemoteMeta page meta, drift report, publish status…).
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_wpdocs_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_wpdocs_' ) . '%'
			)
		);

		// Custom tables.
		foreach ( array( 'wpdocs_bindings', 'wpdocs_redirects' ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a literal suffix on $wpdb->prefix.
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
		}

		// Cron.
		wp_clear_scheduled_hook( 'wpdocs_check' );
		wp_clear_scheduled_hook( 'wpdocs_sync_legacy' );
		wp_clear_scheduled_hook( 'wpdocs_catalog_rebuild' );
		wp_clear_scheduled_hook( 'giw_cron_sync' );
		wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpdocs' );
		delete_transient( 'wpdocs_cat_rebuild_lock' );

		// File cache: isolated per site in Multisite (`site-{blog_id}/`), root in single-site.
		\Wpdocs\Cache::clear( $blog_id );
	}
}

if ( function_exists( 'delete_site_option' ) ) {
	foreach (
		array(
			'wpdocs_settings',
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
			'wenpai_core_hide_subsite_menu_wpdocs',
		) as $wpdocs_site_opt
	) {
		delete_site_option( $wpdocs_site_opt );
	}
}

if (
	function_exists( 'is_multisite' )
	&& is_multisite()
	&& function_exists( 'get_sites' )
	&& function_exists( 'switch_to_blog' )
	&& function_exists( 'restore_current_blog' )
) {
	$wpdocs_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	if ( is_array( $wpdocs_site_ids ) ) {
		foreach ( $wpdocs_site_ids as $wpdocs_site_id ) {
			$wpdocs_blog_id = (int) $wpdocs_site_id;
			switch_to_blog( $wpdocs_blog_id );
			try {
				wpdocs_uninstall_current_site( $wpdocs_blog_id );
			} finally {
				restore_current_blog();
			}
		}
	}
} else {
	wpdocs_uninstall_current_site();
}

if ( function_exists( 'delete_site_transient' ) ) {
	$wpdocs_plugin_hash = md5( 'wpdocs/wpdocs.php' );
	delete_site_transient( 'wenpai_upd_neg_' . $wpdocs_plugin_hash );
	delete_site_transient( 'wenpai_upd_inf_' . $wpdocs_plugin_hash );
}
