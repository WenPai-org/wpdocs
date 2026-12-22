<?php
/**
 * WenPai suite L0 contracts for WPDocs.
 *
 * Implements:
 * - `wenpai_plugin_display` (white-label brand, title, subtitle, docs/feedback links)
 * - `wenpai_site_diagnostics` + `wenpai_admin_ui_site_diagnostics` (secret-free diagnostics)
 * - `wpcy_service_status` (WPCY Services hub status entry keyed by `wpdocs`)
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Integration;

use Wpdocs\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/SuiteDiagnosticsTrait.php';

final class Suite {
	use SuiteDiagnosticsTrait;

	/** @var bool */
	private static bool $registered = false;

	/**
	 * Register suite-level L0 filter contracts idempotently.
	 */
	public static function register(): void {
		if ( self::$registered || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$registered = true;

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract (D-54).
		add_filter( 'wenpai_site_diagnostics', array( self::class, 'filter_site_diagnostics' ), 20, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics alias (D-54).
		add_filter( 'wenpai_admin_ui_site_diagnostics', array( self::class, 'filter_site_diagnostics' ), 20, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WPCY Services hub contract.
		add_filter( 'wpcy_service_status', array( self::class, 'filter_service_status' ), 20, 2 );
	}

	/**
	 * Reset registration guard (for isolated unit tests).
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Resolve plugin display metadata and white-label state via `wenpai_plugin_display`.
	 *
	 * Hides official wpcy.com / wenpai.org / cyberforums.com URLs when white-label
	 * or `hide_links` is active, while keeping custom non-official URLs if provided.
	 *
	 * @return array{
	 *     brand: string,
	 *     title: string,
	 *     subtitle: string,
	 *     plugin_name: string,
	 *     homepage_url: string,
	 *     docs_url: string,
	 *     feedback_url: string,
	 *     whitelabel: bool,
	 *     hide_links: bool
	 * }
	 */
	public static function display(): array {
		$defaults = array(
			'brand'        => __( '文派文档', 'wpdocs' ),
			'title'        => __( '文派文档', 'wpdocs' ),
			'subtitle'     => __( '文档站读取、Git 同步、文章绑定与旧链跳转。', 'wpdocs' ),
			'plugin_name'  => 'WPDocs',
			'homepage_url' => 'https://wpcy.com/document',
			'docs_url'     => 'https://wpcy.com/document',
			'feedback_url' => 'https://wpcy.com/support',
			'whitelabel'   => false,
			'hide_links'   => false,
		);

		$filtered = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
			? apply_filters( 'wenpai_plugin_display', $defaults, 'wpdocs' )
			: $defaults;

		if ( ! is_array( $filtered ) ) {
			$filtered = $defaults;
		}

		$whitelabel = ! empty( $filtered['whitelabel'] )
			|| ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) );
		$hide_links = ! empty( $filtered['hide_links'] )
			|| $whitelabel
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );

		$brand = isset( $filtered['brand'] ) && is_string( $filtered['brand'] ) && '' !== trim( $filtered['brand'] )
			? trim( $filtered['brand'] )
			: $defaults['brand'];

		$raw_title = isset( $filtered['title'] ) && is_string( $filtered['title'] )
			? trim( $filtered['title'] )
			: '';
		$title     = ( '' !== $raw_title && ( $raw_title !== $defaults['title'] || $brand === $defaults['brand'] ) )
			? $raw_title
			: $brand;

		$subtitle = isset( $filtered['subtitle'] ) && is_string( $filtered['subtitle'] )
			? trim( $filtered['subtitle'] )
			: $defaults['subtitle'];

		$raw_plugin_name = isset( $filtered['plugin_name'] ) && is_string( $filtered['plugin_name'] )
			? trim( $filtered['plugin_name'] )
			: '';
		if ( '' !== $raw_plugin_name && ( $raw_plugin_name !== $defaults['plugin_name'] || ! $whitelabel || $brand === $defaults['brand'] ) ) {
			$plugin_name = $raw_plugin_name;
		} else {
			$plugin_name = $whitelabel && $brand !== $defaults['brand'] ? $brand : $defaults['plugin_name'];
		}

		$homepage_url = isset( $filtered['homepage_url'] ) && is_string( $filtered['homepage_url'] )
			? trim( $filtered['homepage_url'] )
			: $defaults['homepage_url'];
		$docs_url     = isset( $filtered['docs_url'] ) && is_string( $filtered['docs_url'] )
			? trim( $filtered['docs_url'] )
			: $defaults['docs_url'];
		$feedback_url = isset( $filtered['feedback_url'] ) && is_string( $filtered['feedback_url'] )
			? trim( $filtered['feedback_url'] )
			: $defaults['feedback_url'];

		if ( $hide_links ) {
			if ( self::is_official_url( $homepage_url ) ) {
				$homepage_url = '';
			}
			if ( self::is_official_url( $docs_url ) ) {
				$docs_url = '';
			}
			if ( self::is_official_url( $feedback_url ) ) {
				$feedback_url = '';
			}
		}

		return array(
			'brand'        => $brand,
			'title'        => $title,
			'subtitle'     => $subtitle,
			'plugin_name'  => $plugin_name,
			'homepage_url' => $homepage_url,
			'docs_url'     => $docs_url,
			'feedback_url' => $feedback_url,
			'whitelabel'   => $whitelabel || $hide_links,
			'hide_links'   => $hide_links,
		);
	}

	/**
	 * Filter `wenpai_site_diagnostics` and `wenpai_admin_ui_site_diagnostics`.
	 *
	 * @param mixed $entries Existing site diagnostics entries.
	 * @return array<string|int,mixed>
	 */
	public static function filter_site_diagnostics( $entries ): array {
		if ( ! is_array( $entries ) ) {
			$entries = array();
		}

		$existing          = isset( $entries['wpdocs'] ) && is_array( $entries['wpdocs'] ) ? $entries['wpdocs'] : array();
		$entries['wpdocs'] = array_merge( $existing, self::diagnostics_entry() );
		return $entries;
	}

	/**
	 * Filter `wpcy_service_status` for the `wpdocs` service key.
	 *
	 * @param mixed $status   Existing WPCY service status map.
	 * @param mixed $settings Optional WPCY settings snapshot.
	 * @return array<string,mixed>
	 */
	public static function filter_service_status( $status, $settings = array() ): array {
		unset( $settings );
		if ( ! is_array( $status ) ) {
			$status = array();
		}

		$snapshot     = self::status_snapshot();
		$settings_url = self::settings_url( 'settings' );

		$existing         = isset( $status['wpdocs'] ) && is_array( $status['wpdocs'] ) ? $status['wpdocs'] : array();
		$status['wpdocs'] = array_merge(
			$existing,
			array(
			'configured'   => $snapshot['configured'],
			'active'       => $snapshot['active'],
			'state'        => $snapshot['state'],
			'status'       => $snapshot['state'],
			'pill'         => $snapshot['pill'],
			'summary'      => $snapshot['summary'],
			'action_label' => 'ok' === $snapshot['state']
				? __( '管理文档', 'wpdocs' )
				: __( '前往配置', 'wpdocs' ),
			'action_url'   => $settings_url,
			'settings_url' => $settings_url,
			)
		);

		return $status;
	}

	/**
	 * Resolve canonical WPDocs admin URL.
	 */
	public static function settings_url( string $tab = 'settings' ): string {
		if ( class_exists( Menu::class ) && function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
			return Menu::url( $tab );
		}
		$args = array( 'page' => 'wpdocs' );
		if ( '' !== $tab && 'overview' !== $tab ) {
			$args['tab'] = $tab;
		}
		$path = 'options-general.php?' . http_build_query( $args );
		return function_exists( 'admin_url' ) ? (string) admin_url( $path ) : $path;
	}

	/**
	 * Detect whether WPMind is active on this site.
	 */
	private static function is_wpmind_active(): bool {
		if ( function_exists( 'wpmind_is_available' ) && (bool) wpmind_is_available() ) {
			return true;
		}
		if ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpmind_is_available', false ) ) {
			return true;
		}
		if ( defined( 'WPMIND_VERSION' ) || class_exists( 'WPMind\\Plugin', false ) || class_exists( 'WPMind\\WPMind', false ) ) {
			return true;
		}
		if ( function_exists( 'get_option' ) ) {
			$active = get_option( 'active_plugins', array() );
			if ( is_array( $active ) && in_array( 'wpmind/wpmind.php', $active, true ) ) {
				return true;
			}
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network ) && array_key_exists( 'wpmind/wpmind.php', $network ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a URL points to an official WenPai / WPCY / CyberForums host.
	 */
	private static function is_official_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		$host  = is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( '' === $host ) {
			return false;
		}
		foreach ( array( 'wpcy.com', 'wenpai.org', 'wenpai.cn', 'cyberforums.com' ) as $official ) {
			if ( $host === $official || str_ends_with( $host, '.' . $official ) ) {
				return true;
			}
		}
		return false;
	}
}
