<?php
/**
 * Idempotent demo fixture seeder & lossless rollback controller for WPDocs (DEMO-STD-2026-21).
 *
 * Refuses execution in `production` unless `$allow_prod === true`, snapshots exact
 * pre-seed option existence/values into `_wpdocs_demo_backup`, and restores cleanly.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Demo;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Compat\Legacy;
use Wpdocs\Redirect\Repository as RedirectRepo;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class DemoFixtures {

	public const BACKUP_OPTION = '_wpdocs_demo_backup';
	public const STATE_OPTION  = '_wpdocs_demo_state';

	/**
	 * Options snapshotted and managed by DemoFixtures.
	 *
	 * @var array<int, string>
	 */
	public const MANAGED_OPTIONS = array(
		'wpdocs_settings',
		'wpdocs_state',
		'wpdocs_log',
		'wpdocs_health',
		'wpdocs_metrics_v1',
	);

	/**
	 * Detect current WordPress environment type (`production` when unspecified).
	 */
	public static function environment_type(): string {
		if ( isset( $GLOBALS['wpdocs_test_env_type'] ) && is_string( $GLOBALS['wpdocs_test_env_type'] ) && '' !== $GLOBALS['wpdocs_test_env_type'] ) {
			return strtolower( trim( $GLOBALS['wpdocs_test_env_type'] ) );
		}
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$env = strtolower( trim( (string) wp_get_environment_type() ) );
			return '' !== $env ? $env : 'production';
		}
		return 'production';
	}

	/**
	 * Guard against accidental demo mutation on a production site.
	 *
	 * @return true|\WP_Error
	 */
	public static function guard_environment( bool $allow_prod = false ) {
		$env = self::environment_type();
		if ( 'production' === $env && ! $allow_prod ) {
			return new \WP_Error(
				'wpdocs_demo_production_refused',
				__( '当前站点为生产环境（production），已拒绝写入演示数据；如确需在演示环境执行请显式传入 --allow-prod。', 'wpdocs' )
			);
		}
		return true;
	}

	/**
	 * Seed deterministic synthetic demo state (`empty`|`demo`|`error`|`multisite`).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function seed( string $state = DemoCatalog::STATE_DEMO, bool $allow_prod = false ) {
		$guard = self::guard_environment( $allow_prod );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
			return $guard;
		}

		$normalized = strtolower( trim( $state ) );
		if ( ! in_array( $normalized, DemoCatalog::states(), true ) ) {
			return new \WP_Error(
				'wpdocs_demo_invalid_state',
				sprintf(
					/* translators: %s: requested demo state */
					__( '不支持的演示状态：%s（可选 empty、demo、error、multisite）。', 'wpdocs' ),
					$state
				)
			);
		}

		self::ensure_backup_snapshot();

		$payload = DemoCatalog::payload( $normalized );
		$options = isset( $payload['options'] ) && is_array( $payload['options'] ) ? $payload['options'] : array();
		foreach ( $options as $opt_key => $opt_val ) {
			update_option( (string) $opt_key, $opt_val, false );
		}

		$seeded_bindings  = self::maybe_seed_bindings( is_array( $payload['bindings'] ?? null ) ? $payload['bindings'] : array() );
		$seeded_redirects = self::maybe_seed_redirects( is_array( $payload['redirects'] ?? null ) ? $payload['redirects'] : array() );

		$meta = array(
			'active'           => true,
			'state'            => $normalized,
			'environment'      => self::environment_type(),
			'seeded_at'        => time(),
			'seeded_bindings'  => $seeded_bindings,
			'seeded_redirects' => $seeded_redirects,
		);
		update_option( self::STATE_OPTION, $meta, false );

		return $meta;
	}

	/**
	 * Restore exact pre-demo options and remove all `_wpdocs_demo_*` metadata keys.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function reset( bool $allow_prod = false ) {
		$guard = self::guard_environment( $allow_prod );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
			return $guard;
		}

		$sentinel = new \stdClass();
		$backup   = get_option( self::BACKUP_OPTION, $sentinel );
		$state    = get_option( self::STATE_OPTION, array() );
		$restored = 0;

		if ( is_array( $state ) ) {
			self::maybe_cleanup_seeded_rows( $state );
		}

		if ( $sentinel !== $backup && is_array( $backup ) && isset( $backup['options'] ) && is_array( $backup['options'] ) ) {
			foreach ( $backup['options'] as $opt_key => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( ! empty( $entry['existed'] ) ) {
					update_option( (string) $opt_key, $entry['value'] ?? null, false );
				} else {
					delete_option( (string) $opt_key );
				}
				++$restored;
			}
		}

		delete_option( self::BACKUP_OPTION );
		delete_option( self::STATE_OPTION );

		return array(
			'reset'            => true,
			'restored_options' => $restored,
		);
	}

	/**
	 * Inspect current demo fixture status without mutating state.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		$sentinel   = new \stdClass();
		$backup     = get_option( self::BACKUP_OPTION, $sentinel );
		$state      = get_option( self::STATE_OPTION, array() );
		$has_backup = ( $sentinel !== $backup && is_array( $backup ) );

		return array(
			'active'      => is_array( $state ) && ! empty( $state['active'] ),
			'state'       => is_array( $state ) && isset( $state['state'] ) ? (string) $state['state'] : 'none',
			'seeded_at'   => is_array( $state ) && isset( $state['seeded_at'] ) ? (int) $state['seeded_at'] : 0,
			'has_backup'  => $has_backup,
			'environment' => self::environment_type(),
		);
	}

	/**
	 * Capture pre-demo option snapshot once (idempotent across repeated `seed()` calls).
	 */
	private static function ensure_backup_snapshot(): void {
		$sentinel = new \stdClass();
		$existing = get_option( self::BACKUP_OPTION, $sentinel );
		if ( $sentinel !== $existing && is_array( $existing ) && isset( $existing['options'] ) ) {
			return;
		}

		$keys = self::MANAGED_OPTIONS;
		foreach ( self::MANAGED_OPTIONS as $k ) {
			if ( isset( Legacy::OPTION_MAP[ $k ] ) ) {
				$keys[] = Legacy::OPTION_MAP[ $k ];
			}
		}

		$snap = array();
		foreach ( array_unique( $keys ) as $opt_key ) {
			$val              = get_option( $opt_key, $sentinel );
			$existed          = ( $sentinel !== $val );
			$snap[ $opt_key ] = array(
				'existed' => $existed,
				'value'   => $existed ? $val : null,
			);
		}

		update_option(
			self::BACKUP_OPTION,
			array(
				'captured_at' => time(),
				'options'     => $snap,
			),
			false
		);
	}

	/**
	 * Upsert synthetic binding rows when custom bindings table is available.
	 *
	 * @param array<int, array<string, mixed>> $rows Binding rows.
	 * @return array<int, int> Inserted/updated row IDs.
	 */
	private static function maybe_seed_bindings( array $rows ): array {
		if ( array() === $rows || ! class_exists( BindRepo::class ) || ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
			return array();
		}
		if ( ! method_exists( $GLOBALS['wpdb'], 'insert' ) && ! method_exists( $GLOBALS['wpdb'], 'replace' ) ) {
			return array();
		}
		$ids = array();
		foreach ( $rows as $row ) {
			try {
				$id = (int) BindRepo::upsert( $row );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return $ids;
	}

	/**
	 * Upsert synthetic redirect rows when custom redirects table is available.
	 *
	 * @param array<int, array<string, mixed>> $rows Redirect rows.
	 * @return array<int, int> Inserted/updated row IDs.
	 */
	private static function maybe_seed_redirects( array $rows ): array {
		if ( array() === $rows || ! class_exists( RedirectRepo::class ) || ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
			return array();
		}
		if ( ! method_exists( $GLOBALS['wpdb'], 'insert' ) && ! method_exists( $GLOBALS['wpdb'], 'replace' ) ) {
			return array();
		}
		$ids = array();
		foreach ( $rows as $row ) {
			try {
				$id = (int) RedirectRepo::upsert( $row );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return $ids;
	}

	/**
	 * Remove any binding/redirect rows recorded during demo seeding.
	 *
	 * @param array<string, mixed> $state Stored demo state metadata.
	 */
	private static function maybe_cleanup_seeded_rows( array $state ): void {
		if ( isset( $state['seeded_bindings'] ) && is_array( $state['seeded_bindings'] ) && class_exists( BindRepo::class ) ) {
			foreach ( $state['seeded_bindings'] as $row_id ) {
				try {
					BindRepo::delete( (int) $row_id );
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
		}
		if ( isset( $state['seeded_redirects'] ) && is_array( $state['seeded_redirects'] ) && class_exists( RedirectRepo::class ) ) {
			foreach ( $state['seeded_redirects'] as $row_id ) {
				try {
					RedirectRepo::delete( (int) $row_id );
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
		}
	}
}
