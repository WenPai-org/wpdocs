<?php
/**
 * Multisite M2 scope banner & Network Admin menu policy UI for WPDocs (MULTISITE-STD-2026-20).
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Admin;

use Wpdocs\Integration\Suite;
use Wpdocs\MultisiteStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( MultisiteStore::class, false ) && is_readable( dirname( __DIR__ ) . '/MultisiteStore.php' ) ) {
	require_once dirname( __DIR__ ) . '/MultisiteStore.php';
}

final class MultisiteUI {

	public const NETWORK_PAGE_SLUG = 'wpdocs-network';
	public const NONCE_ACTION      = 'wpdocs_network_settings';
	public const NONCE_NAME        = 'wpdocs_network_nonce';

	/** @var bool */
	private static bool $registered = false;

	/**
	 * Register Network Admin menu and POST handler when Multisite is active.
	 */
	public static function register(): void {
		if ( self::$registered || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$registered = true;

		add_action( 'network_admin_menu', array( self::class, 'register_network_menu' ) );
		add_action( 'network_admin_edit_' . self::NETWORK_PAGE_SLUG, array( self::class, 'handle_network_save' ) );
	}

	/**
	 * Reset static registration guard for unit tests.
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Register Network Admin settings submenu (`settings.php?page=wpdocs-network`).
	 */
	public static function register_network_menu(): void {
		$display = class_exists( Suite::class ) ? Suite::display() : array();
		$title   = ! empty( $display['title'] ) ? (string) $display['title'] : __( '文派文档', 'wpdocs' );
		$label   = __( '文档', 'wpdocs' );
		if ( class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'register' ) ) {
			\Wenpai_Admin_Menu::register(
				array(
					'slug'       => self::NETWORK_PAGE_SLUG,
					'label'      => $label,
					'title'      => $title,
					'capability' => 'manage_network_options',
					'network'    => true,
					'render'     => array( self::class, 'render_network_page' ),
				)
			);
			return;
		}
		if ( ! function_exists( 'add_submenu_page' ) ) {
			return;
		}
		add_submenu_page(
			'settings.php',
			$title,
			$label,
			'manage_network_options',
			self::NETWORK_PAGE_SLUG,
			array( self::class, 'render_network_page' )
		);
	}

	/**
	 * Resolve Network Admin policy URL.
	 *
	 * @param array<string, string> $extra Extra query args.
	 */
	public static function network_page_url( array $extra = array() ): string {
		$args = array_merge( array( 'page' => self::NETWORK_PAGE_SLUG ), $extra );
		$base = function_exists( 'network_admin_url' ) ? network_admin_url( 'settings.php' ) : 'settings.php';
		return function_exists( 'add_query_arg' ) ? (string) add_query_arg( $args, $base ) : $base . '?' . http_build_query( $args );
	}

	/**
	 * Return compact subsite M2 isolation banner markup when running under WordPress Multisite.
	 */
	public static function subsite_scope_banner_html(): string {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return '';
		}
		if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner_html' ) ) {
			return '';
		}
		$inspected   = MultisiteStore::inspect_fields();
		$const_count = 0;
		foreach ( $inspected as $meta ) {
			if ( is_array( $meta ) && 'constant' === ( $meta['source'] ?? '' ) ) {
				++$const_count;
			}
		}
		$desc = __( '当前子站的文档源模式、文章绑定、旧链跳转与 API 凭据均按站点独立存储，互不覆盖。', 'wpdocs' );
		if ( $const_count > 0 ) {
			$desc .= ' ' . sprintf(
				/* translators: %d: count of wp-config constant locked fields */
				__( '另有 %d 项连接参数由 wp-config.php 常量固定。', 'wpdocs' ),
				$const_count
			);
		}
		return (string) \Wenpai_Admin_UI::multisite_scope_banner_html(
			array(
				'scope'         => 'site',
				'title'         => __( '当前子站独立配置', 'wpdocs' ),
				'desc'          => $desc,
				'network_url'   => self::network_page_url(),
				'network_label' => __( '网络菜单策略', 'wpdocs' ),
			)
		);
	}

	/**
	 * Echo subsite M2 isolation scope banner when active.
	 */
	public static function render_subsite_banner(): void {
		$html = self::subsite_scope_banner_html();
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped markup.
		}
	}

	/**
	 * Handle Network Admin POST submission for `hide_subsite_menu`.
	 */
	public static function handle_network_save(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '权限不足，需要多站点网络超级管理员权限。', 'wpdocs' ), 403 );
			}
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified via check_admin_referer above.
		$raw    = isset( $_POST['hide_subsite_menu'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['hide_subsite_menu'] ) ) : '0';
		$hidden = in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
		$res    = MultisiteStore::set_subsite_menu_hidden( $hidden );
		$flag   = ( function_exists( 'is_wp_error' ) && is_wp_error( $res ) ) ? 'error' : 'updated';

		$target = self::network_page_url( array( $flag => '1' ) );
		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $target );
		}
		if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
			exit;
		}
	}

	/**
	 * Render Network Admin M2 policy screen inside `.wenpai-app` shell.
	 */
	public static function render_network_page(): void {
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		$display = class_exists( Suite::class ) ? Suite::display() : array();
		$brand   = ! empty( $display['brand'] ) ? (string) $display['brand'] : __( '文派文档', 'wpdocs' );
		$hidden  = MultisiteStore::is_subsite_menu_hidden();
		$action  = function_exists( 'network_admin_url' )
			? network_admin_url( 'edit.php?action=' . self::NETWORK_PAGE_SLUG )
			: 'edit.php?action=' . self::NETWORK_PAGE_SLUG;

		$shell_args = array(
			'slug'       => 'wpdocs-network',
			'name'       => $brand,
			'home_url'   => self::network_page_url(),
			'current'    => 'network',
			'tabs'       => array(
				array(
					'id'    => 'network',
					'label' => __( '文派多站点策略', 'wpdocs' ),
					'url'   => self::network_page_url(),
				),
			),
			'version'    => ( ! empty( $display['plugin_name'] ) ? (string) $display['plugin_name'] : 'WPDocs' ) . ' ' . ( defined( 'WPDOCS_VERSION' ) ? WPDOCS_VERSION : '0.4.0' ),
			'doc_url'    => array_key_exists( 'docs_url', $display ) ? (string) $display['docs_url'] : ( ! empty( $display['whitelabel'] ) ? '' : 'https://wpcy.com/document' ),
			'doc_label'  => __( '使用文档', 'wpdocs' ),
			'whitelabel' => ! empty( $display['whitelabel'] ),
		);

		if ( class_exists( 'Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::open( $shell_args );
		} else {
			echo '<div class="wrap wenpai-app">';
		}

		View::page_head(
			__( '文派多站点策略', 'wpdocs' ),
			__( '各子站独立维护配置，网络层仅管理子站后台菜单可见性。', 'wpdocs' )
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag.
		if ( isset( $_GET['updated'] ) && '1' === (string) wp_unslash( $_GET['updated'] ) && class_exists( 'Wenpai_Admin_UI', false ) ) {
			echo \Wenpai_Admin_UI::notice_html( array( 'level' => 'ok', 'text' => __( '文派多站点菜单可见性策略已保存。', 'wpdocs' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
			\Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope' => 'network',
					'title' => __( '子站独立隔离模式', 'wpdocs' ),
					'desc'  => __( '各子站独立维护自己的文档源、文章绑定表、旧链跳转表、缓存目录与 API 凭据；删除子站时自动清理该站专属数据。', 'wpdocs' ),
				)
			);
		}

		echo '<form method="post" action="' . esc_url( $action ) . '" id="wpdocs-network-form">';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		}
		echo '<section class="card">';
		echo '<h2 class="section-title">' . esc_html__( '子站后台菜单管理', 'wpdocs' ) . '</h2>';
		echo '<p class="section-desc">' . esc_html__( '开启隐藏后，普通子站管理员将不显示「文派文档」入口；网络超级管理员仍可在任意子站正常访问与维护。', 'wpdocs' ) . '</p>';
		if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
			\Wenpai_Admin_UI::network_hide_subsite_menu_row(
				array(
					'name'    => 'hide_subsite_menu',
					'checked' => $hidden,
					'title'   => __( '对普通子站管理员隐藏插件菜单', 'wpdocs' ),
					'desc'    => __( '隐藏后仅网络超级管理员可在子站后台进入文派文档配置。', 'wpdocs' ),
				)
			);
		}
		echo '<div class="wenpai-actions"><button type="submit" class="btn btn-primary">' . esc_html__( '保存网络策略', 'wpdocs' ) . '</button></div>';
		echo '</section></form>';

		if ( class_exists( 'Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::close( $shell_args );
		} else {
			echo '</div>';
		}
	}
}
