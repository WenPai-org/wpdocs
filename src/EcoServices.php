<?php
/**
 * Canonical EcoServiceGuard bridge for WPDocs.
 *
 * Declares only canonical EcosystemCatalog service IDs consumed by WPDocs and
 * exposes zero-HTTP runtime state helpers for updater, docs sync, and abilities.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class EcoServices {

	public const OPTION_KEY = 'wpdocs_eco_services';
	public const ENV_PREFIX = 'WPDOCS';

	/**
	 * Canonical WenPai EcosystemCatalog service IDs consumed by WPDocs.
	 *
	 * @var array<int, string>
	 */
	public const DECLARED_SERVICES = array(
		'wpbridge_updates',
		'cocobook_kb_mcp',
		'wpmind_ai_gateway',
	);

	/**
	 * Cached EcoServiceGuard singleton.
	 *
	 * @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	private static ?\WenPai\PluginCore\Ecosystem\EcoServiceGuard $guard = null;

	/**
	 * Ensure bundled WenPai Plugin Core is registered and booted when available.
	 */
	public static function ensure_core_loaded(): void {
		if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return;
		}
		$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $core_loader ) ) {
			require_once $core_loader;
		}
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
	}

	/**
	 * Return shared EcoServiceGuard instance for WPDocs declared canonical services.
	 *
	 * @param bool $fresh Force re-instantiation (for isolated unit tests).
	 */
	public static function guard( bool $fresh = false ): ?\WenPai\PluginCore\Ecosystem\EcoServiceGuard {
		self::ensure_core_loaded();
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return null;
		}
		if ( $fresh || null === self::$guard ) {
			self::$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'wpdocs',
				self::DECLARED_SERVICES,
				array(
					'option_key' => self::OPTION_KEY,
					'env_prefix' => self::ENV_PREFIX,
				)
			);
		}
		return self::$guard;
	}

	/**
	 * Check whether a declared canonical service is currently enabled.
	 */
	public static function is_enabled( string $service_id ): bool {
		$guard = self::guard();
		if ( null === $guard ) {
			return in_array( $service_id, self::DECLARED_SERVICES, true );
		}
		return $guard->is_service_enabled( $service_id );
	}

	/**
	 * Return boolean enabled map keyed by canonical service ID.
	 *
	 * @return array<string, bool>
	 */
	public static function states(): array {
		$out = array();
		foreach ( self::DECLARED_SERVICES as $sid ) {
			$out[ $sid ] = self::is_enabled( $sid );
		}
		return $out;
	}

	/**
	 * Reset cached guard singleton (for isolated unit tests).
	 */
	public static function reset(): void {
		self::$guard = null;
	}
}
