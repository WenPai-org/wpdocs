<?php
/**
 * WenPai Cloud Bridge self-updater adapter for WPDocs.
 *
 * Delegates Update URI checks, plugin details modal formatting, SHA-256 / Ed25519
 * integrity verification, and negative caching to
 * `\WenPai\PluginCore\Updater\UpdaterClient`, while preserving override hooks
 * (`wpdocs_updater_override`, `wenpai_updater_override`) and sanitizing modal
 * HTML sections via `wp_kses_post()`.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class Updater {

	public const VERSION         = '1.0.0';
	public const API_URL         = 'https://updates.wenpai.net/api/v1';
	public const PLUGIN_HOME_URL = 'https://wpcy.com/document';

	/**
	 * Plugin basename (`wpdocs/wpdocs.php`).
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin directory slug (`wpdocs`).
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Current installed version.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Underlying Plugin Core UpdaterClient instance.
	 *
	 * @var \WenPai\PluginCore\Updater\UpdaterClient|null
	 */
	private ?\WenPai\PluginCore\Updater\UpdaterClient $client = null;

	/**
	 * Whether WordPress update hooks were registered.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Singleton instance registered during Plugin::boot().
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Register the default WPDocs updater instance once.
	 */
	public static function register_default(): ?self {
		if ( null !== self::$instance ) {
			return self::$instance;
		}
		if ( ! defined( 'WPDOCS_FILE' ) || ! defined( 'WPDOCS_VERSION' ) ) {
			return null;
		}
		$basename = function_exists( 'plugin_basename' )
			? plugin_basename( WPDOCS_FILE )
			: 'wpdocs/wpdocs.php';

		self::$instance = new self( $basename, (string) WPDOCS_VERSION );
		return self::$instance;
	}

	/**
	 * Reset singleton instance (for isolated unit tests).
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Initialize updater and attach WordPress hooks unless overridden.
	 *
	 * @param string               $plugin_file Plugin basename.
	 * @param string               $version     Installed plugin version.
	 * @param array<string, mixed> $options     Optional UpdaterClient overrides.
	 */
	public function __construct( string $plugin_file, string $version, array $options = array() ) {
		$this->plugin_file = ltrim( $plugin_file, '/\\' );
		$dir               = dirname( $this->plugin_file );
		$this->slug        = ( '' !== $dir && '.' !== $dir ) ? $dir : 'wpdocs';
		$this->version     = $version;

		self::ensure_core_loaded();

		if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			$defaults = array(
				'slug'            => $this->slug,
				'home_url'        => self::PLUGIN_HOME_URL,
				'api_url'         => self::API_URL,
				'override_filter' => 'wpdocs_updater_override',
				'brand_callback'  => array( self::class, 'resolve_whitelabel_brand' ),
			);
			if ( defined( 'WPDOCS_DIR' ) ) {
				$defaults['plugins_root'] = dirname( rtrim( (string) WPDOCS_DIR, '/\\' ) );
			}

			$this->client     = new \WenPai\PluginCore\Updater\UpdaterClient(
				$this->plugin_file,
				$this->version,
				array_merge( $defaults, $options )
			);
			$this->registered = $this->client->register();
			if ( $this->registered && function_exists( 'add_filter' ) ) {
				add_filter( 'plugins_api', array( $this, 'sanitize_plugin_info_result' ), 21, 3 );
			}
			return;
		}

		$is_overridden = false;
		if ( function_exists( 'apply_filters' ) ) {
			$is_overridden = (bool) apply_filters( 'wpdocs_updater_override', false, $this->slug, $this->plugin_file );
			if ( ! $is_overridden ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite hook.
				$is_overridden = (bool) apply_filters( 'wenpai_updater_override', false, $this->slug, $this->plugin_file );
			}
		}

		if ( ! $is_overridden && function_exists( 'add_filter' ) ) {
			add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
			add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
			$this->registered = true;
		}
	}

	/**
	 * Ensure bundled WenPai Plugin Core is registered and booted when available.
	 */
	public static function ensure_core_loaded(): void {
		if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			return;
		}
		$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $core_loader ) ) {
			require_once $core_loader;
		}
		if ( ! class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
	}

	/**
	 * Resolve active white-label brand name from Integration\Suite when loaded.
	 */
	public static function resolve_whitelabel_brand(): string {
		if ( class_exists( '\Wpdocs\Integration\Suite', false ) ) {
			$display = \Wpdocs\Integration\Suite::display();
			if ( ! empty( $display['whitelabel'] ) && ! empty( $display['brand'] ) && is_string( $display['brand'] ) ) {
				return trim( $display['brand'] );
			}
			return '';
		}
		if ( function_exists( 'apply_filters' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite hook.
			$filtered = apply_filters( 'wenpai_plugin_display', array(), 'wpdocs' );
			if ( is_array( $filtered ) && ! empty( $filtered['brand'] ) && is_string( $filtered['brand'] ) ) {
				$brand = trim( $filtered['brand'] );
				if ( '' !== $brand && '文派文档' !== $brand && 'WPDocs' !== $brand ) {
					return $brand;
				}
			}
		}
		return '';
	}

	/**
	 * Expose underlying Plugin Core UpdaterClient instance.
	 */
	public function client(): ?\WenPai\PluginCore\Updater\UpdaterClient {
		return $this->client;
	}

	/**
	 * Whether update hooks were registered (false when yielded to override filter).
	 */
	public function is_registered(): bool {
		return $this->registered;
	}

	/**
	 * Check for plugin updates via Update URI (`update_plugins_updates.wenpai.net`).
	 *
	 * @param array<string, mixed>|object|false $update      Existing update payload.
	 * @param array<string, mixed>              $plugin_data Local plugin header data.
	 * @param string                            $plugin_file Plugin basename.
	 * @param string[]                          $locales     Installed locales.
	 * @return array<string, mixed>|object|false
	 */
	public function check_update( $update, array $plugin_data, string $plugin_file, array $locales ) {
		if ( $plugin_file !== $this->plugin_file || null === $this->client ) {
			return $update;
		}
		if ( ! isset( $plugin_data['Version'] ) || '' === trim( (string) $plugin_data['Version'] ) ) {
			$plugin_data['Version'] = $this->version;
		}
		return $this->client->check_update( $update, $plugin_data, $plugin_file, $locales );
	}

	/**
	 * Plugin details modal metadata (`plugins_api`) with `wp_kses_post` section sanitization.
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || (string) $args->slug !== $this->slug || null === $this->client ) {
			return $result;
		}
		$info = $this->client->plugin_info( $result, $action, $args );
		return self::sanitize_info_sections( $info );
	}

	/**
	 * Filter callback (`plugins_api`, priority 21): sanitize modal sections via `wp_kses_post()`.
	 *
	 * @param false|object|array<string, mixed> $result Result returned by UpdaterClient.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function sanitize_plugin_info_result( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || (string) $args->slug !== $this->slug ) {
			return $result;
		}
		return self::sanitize_info_sections( $result );
	}

	/**
	 * Apply `wp_kses_post()` to every HTML section string on a `plugins_api` payload.
	 *
	 * @param mixed $info Candidate `plugins_api` payload.
	 * @return mixed
	 */
	public static function sanitize_info_sections( $info ) {
		if ( ! is_object( $info ) || ! isset( $info->sections ) || ! is_array( $info->sections ) ) {
			return $info;
		}
		if ( ! function_exists( 'wp_kses_post' ) ) {
			return $info;
		}
		$sanitized = array();
		foreach ( $info->sections as $key => $html ) {
			$sanitized[ $key ] = is_string( $html ) ? wp_kses_post( $html ) : $html;
		}
		$info->sections = $sanitized;
		return $info;
	}
}
