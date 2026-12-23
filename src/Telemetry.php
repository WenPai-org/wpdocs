<?php
/**
 * SuiteRegistrar M2 registration & D-54 opt-in zero-PII UsageBeacon for WPDocs.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

use Wpdocs\Admin\Menu;
use Wpdocs\Integration\Suite;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( MultisiteStore::class, false ) && is_readable( __DIR__ . '/MultisiteStore.php' ) ) {
	require_once __DIR__ . '/MultisiteStore.php';
}

final class Telemetry {

	public const OPT_IN_OPTION = 'wpdocs_telemetry_opt_in';
	public const POST_ACTION   = 'wpdocs_save_telemetry';
	public const NONCE_ACTION  = 'wpdocs_telemetry_opt_in';
	public const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';
	public const CRON_HOOK     = 'wenpai_core_usage_beacon_wpdocs';

	/** @var bool */
	private static bool $initialized = false;

	/**
	 * Register admin-post toggle handler idempotently.
	 */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$initialized = true;
		add_action( 'admin_post_' . self::POST_ACTION, array( self::class, 'handle_post_save' ) );
	}

	/**
	 * Reset static initialization guard for unit tests.
	 */
	public static function reset(): void {
		self::$initialized = false;
	}

	/**
	 * Whether anonymous telemetry is explicitly opted in (strictly false by default; false under white-label).
	 */
	public static function is_opted_in(): bool {
		if ( class_exists( Suite::class ) ) {
			$disp = Suite::display();
			if ( ! empty( $disp['whitelabel'] ) ) {
				return false;
			}
		}
		$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
		if ( is_bool( $val ) ) {
			return $val;
		}
		if ( is_int( $val ) ) {
			return 1 === $val;
		}
		if ( is_string( $val ) ) {
			return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return false;
	}

	/**
	 * Persist explicit opt-in flag (`autoload = false`) and sync EcoServiceGuard + UsageBeacon cron.
	 */
	public static function set_opt_in( bool $enabled ): bool {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPT_IN_OPTION, $enabled ? 1 : 0, false );
		}
		MultisiteStore::ensure_core_loaded();
		if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' ) ) {
			$sid = \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID;
			( new \WenPai\PluginCore\Ecosystem\EcoServiceGuard( 'wpdocs', array( $sid ) ) )
				->set_service_enabled( $sid, $enabled );
			( new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'wpdocs',
				array( $sid ),
				array(
					'option_key' => 'wpdocs_eco_services',
					'env_prefix' => 'WPDOCS',
				)
			) )->set_service_enabled( $sid, $enabled );
		}
		if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
			$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpdocs' );
			if ( null !== $beacon ) {
				$beacon->register_cron();
			}
		}
		return true;
	}

	/**
	 * Register WPDocs with `SuiteRegistrar` (Profile M2 + zero-PII UsageBeacon).
	 */
	public static function register_suite(): bool {
		MultisiteStore::ensure_core_loaded();
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
			return false;
		}
		\WenPai\PluginCore\Ecosystem\SuiteRegistrar::register(
			array(
				'slug'              => 'wpdocs',
				'name'              => ( function_exists( 'did_action' ) && did_action( 'init' ) ) ? __( '文派文档', 'wpdocs' ) : '文派文档',
				'plugin_name'       => 'WPDocs',
				'version'           => defined( 'WPDOCS_VERSION' ) ? (string) WPDOCS_VERSION : '0.4.0',
				'homepage_url'      => 'https://wpcy.com/document',
				'docs_url'          => 'https://wpcy.com/document',
				'support_url'       => 'https://wpcy.com/support',
				'multisite_profile' => MultisiteStore::PROFILE,
				'store'             => MultisiteStore::store(),
				'diagnostics'       => array( self::class, 'diagnostics_payload' ),
				'status'            => array( self::class, 'suite_status_payload' ),
				'telemetry'         => self::beacon_spec(),
			)
		);
		return true;
	}

	/**
	 * Declarative zero-PII UsageBeacon spec.
	 *
	 * @return array<string, mixed>
	 */
	public static function beacon_spec(): array {
		return array(
			'endpoint'          => self::ENDPOINT_URL,
			'opt_in_option'     => self::OPT_IN_OPTION,
			'features_callback' => array( self::class, 'enabled_features' ),
		);
	}

	/**
	 * Return secret-free anonymous feature identifiers for UsageBeacon (zero URLs, tokens, or PII).
	 *
	 * @return array<int, string>
	 */
	public static function enabled_features(): array {
		$mode     = Settings::content_mode();
		$features = array( 'content_' . $mode );
		if ( Settings::CONTENT_COCOBOOK === $mode ) {
			$features[] = 'rollout_' . Settings::mode();
			if ( Settings::comments_enabled() ) {
				$features[] = 'unified_comments';
			}
		} elseif ( Settings::CONTENT_GIT === $mode ) {
			$features[] = 'git_' . Settings::git_provider();
		}
		if ( (bool) Settings::get( 'redirects' ) ) {
			$features[] = 'legacy_redirects';
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$features[] = 'multisite_m2';
		}
		return $features;
	}

	/**
	 * SuiteRegistrar baseline diagnostics callback (coexists with `Integration\Suite` at priority 20).
	 *
	 * @return array<string, mixed>
	 */
	public static function diagnostics_payload(): array {
		$snap = Suite::status_snapshot();
		return array(
			'version' => defined( 'WPDOCS_VERSION' ) ? (string) WPDOCS_VERSION : '0.4.0',
			'health'  => 'bad' === $snap['state'] ? 'error' : ( 'warn' === $snap['state'] ? 'warn' : 'ok' ),
			'summary' => (string) $snap['summary'],
			'details' => array(
				'content_mode'    => (string) $snap['content_mode'],
				'bindings_active' => (int) $snap['bindings_active'],
			),
		);
	}

	/**
	 * SuiteRegistrar baseline service status callback.
	 *
	 * @return array<string, mixed>
	 */
	public static function suite_status_payload(): array {
		$snap = Suite::status_snapshot();
		return array(
			'status'       => 'bad' === $snap['state'] ? 'error' : ( 'warn' === $snap['state'] ? 'warn' : 'ok' ),
			'summary'      => (string) $snap['summary'],
			'action_label' => 'ok' === $snap['state'] ? __( '管理文档', 'wpdocs' ) : __( '前往配置', 'wpdocs' ),
			'action_url'   => Suite::settings_url( 'settings' ),
		);
	}

	/**
	 * Build D-54 `telemetry_opt_in` config array for `Wenpai_Admin_UI::help_page()`.
	 *
	 * @param array<string, mixed> $display Display metadata from `Suite::display()`.
	 * @return array<string, mixed>
	 */
	public static function help_page_config( array $display ): array {
		$action_url = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : 'admin-post.php';
		$nonce      = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( self::NONCE_ACTION ) : '';
		return array(
			'enabled'        => self::is_opted_in(),
			'option_name'    => self::OPT_IN_OPTION,
			'action_url'     => $action_url,
			'ajax_action'    => self::POST_ACTION,
			'nonce'          => $nonce,
			'nonce_name'     => '_wpnonce',
			'endpoint_label' => 'updates.wenpai.net',
			'whitelabel'     => ! empty( $display['whitelabel'] ),
			'hide_links'     => ! empty( $display['hide_links'] ),
		);
	}

	/**
	 * Handle D-54 telemetry opt-in form POST (`manage_options` + nonce guarded).
	 */
	public static function handle_post_save(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '权限不足', 'wpdocs' ), 403 );
			}
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::NONCE_ACTION );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified via check_admin_referer above.
		$raw     = isset( $_POST[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( (string) wp_unslash( $_POST[ self::OPT_IN_OPTION ] ) ) : '0';
		$enabled = in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
		self::set_opt_in( $enabled );

		$target = class_exists( Menu::class ) ? Menu::url( 'help', '', 'saved=1' ) : 'options-general.php?page=wpdocs&tab=help&saved=1';
		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $target );
		}
		if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
			exit;
		}
	}
}
