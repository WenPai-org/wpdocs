<?php
/**
 * Admin menus: wenpai-admin-ui 档 A.
 *
 * @package Wpdocs
 */

namespace Wpdocs\Admin;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Bind\RemoteMeta;
use Wpdocs\Http\BookStackClient;
use Wpdocs\Publish\HttpSource;
use Wpdocs\Redirect\Repository as RedirectRepo;
use Wpdocs\Settings;
use Wpdocs\Client;
use Wpdocs\Catalog;
use Wpdocs\Core;
use Wpdocs\Compat\Legacy;
use Wpdocs\Git\Engine as GitEngine;
use Wpdocs\Import\CocoBook as CocoBookImport;
use Wpdocs\Integration\Suite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/MenuPostHandlerTrait.php';

final class Menu {
	use MenuPostHandlerTrait;

	/**
	 * Build a canonical URL for the single settings page.
	 *
	 * Legacy page slugs remain registered as hidden callbacks, but new links
	 * always use the wpdocs page with tab/section arguments.
	 */
	public static function url( string $tab = 'overview', string $section = '', string $query = '' ): string {
		$args = array();
		if ( '' !== $tab && 'overview' !== $tab ) {
			$args['tab'] = $tab;
		}
		if ( '' !== $section ) {
			$args['section'] = $section;
		}
		if ( '' !== $query ) {
			$extra = array();
			parse_str( ltrim( $query, '&' ), $extra );
			$args = array_merge( $args, $extra );
		}
		if ( class_exists( \Wenpai_Admin_Menu::class, false ) ) {
			return \Wenpai_Admin_Menu::url( 'wpdocs', $args );
		}
		return add_query_arg( array_merge( array( 'page' => 'wpdocs' ), $args ), admin_url( 'options-general.php' ) );
	}

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_init', array( self::class, 'handle_post' ) );
		add_filter( 'admin_title', array( self::class, 'help_admin_title' ), 10, 2 );
		add_filter( 'manage_posts_columns', array( self::class, 'post_column' ) );
		add_action( 'manage_posts_custom_column', array( self::class, 'post_column_content' ), 10, 2 );

		add_action( 'admin_init', array( self::class, 'register_plugin_links' ), 5 );
	}

	public static function register_plugin_links(): void {
		if ( ! defined( 'WPDOCS_FILE' ) || ! class_exists( 'Wenpai_Admin_Shell', false ) || ! method_exists( 'Wenpai_Admin_Shell', 'register_plugin_links' ) ) {
			return;
		}
		$display = class_exists( \Wpdocs\Integration\Suite::class ) ? \Wpdocs\Integration\Suite::display() : array();
		$wl      = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		\Wenpai_Admin_Shell::register_plugin_links(
			WPDOCS_FILE,
			array(
				'slug'         => 'wpdocs',
				'menu_slug'    => 'wpdocs',
				'homepage_url' => ! empty( $display['homepage_url'] ) ? (string) $display['homepage_url'] : ( $wl ? '' : 'https://wpcy.com/document' ),
				'docs_url'     => array_key_exists( 'docs_url', $display ) ? (string) $display['docs_url'] : ( $wl ? '' : 'https://wpcy.com/document' ),
				'support_url'  => array_key_exists( 'feedback_url', $display ) ? (string) $display['feedback_url'] : ( $wl ? '' : 'https://wpcy.com/support' ),
			)
		);
	}

	/**
	 * Null-parent legacy pages have no submenu title; restore the document title.
	 *
	 * @param string $admin_title Full title (already includes site name).
	 * @param string $title       Page title segment (may be empty).
	 */
	public static function help_admin_title( $admin_title, $title ) {
		if ( is_string( $title ) && '' !== $title ) {
			return $admin_title;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page slug.
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		$labels = array(
			'wpdocs-settings'  => __( '设置', 'wpdocs' ),
			'wpdocs-tools'     => __( '工具', 'wpdocs' ),
			'wpdocs-bindings'  => __( '绑定', 'wpdocs' ),
			'wpdocs-redirects' => __( '跳转', 'wpdocs' ),
			'wpdocs-help'      => __( '帮助', 'wpdocs' ),
		);
		if ( ! isset( $labels[ $page ] ) ) {
			return $admin_title;
		}
		return is_string( $admin_title ) ? ( $labels[ $page ] . $admin_title ) : $labels[ $page ];
	}

	public static function menu(): void {
		if ( ! class_exists( \Wpdocs\MultisiteStore::class, false ) && is_readable( WPDOCS_DIR . 'src/MultisiteStore.php' ) ) {
			require_once WPDOCS_DIR . 'src/MultisiteStore.php';
		}
		if ( class_exists( \Wpdocs\MultisiteStore::class ) && \Wpdocs\MultisiteStore::should_hide_subsite_menu() ) {
			return;
		}
		$display = class_exists( Suite::class ) ? Suite::display() : array();
		$title   = ! empty( $display['title'] ) ? (string) $display['title'] : __( '文派文档', 'wpdocs' );
		$label   = ! empty( $display['whitelabel'] ) && ! empty( $display['brand'] )
			? (string) $display['brand']
			: __( '文档', 'wpdocs' );

		if ( class_exists( \Wenpai_Admin_Menu::class, false ) ) {
			\Wenpai_Admin_Menu::register(
				array(
					'slug'   => 'wpdocs',
					'label'  => $label,
					'title'  => $title,
					'render' => array( self::class, 'render_page' ),
				)
			);
		} else {
			add_options_page( $title, $label, 'manage_options', 'wpdocs', array( self::class, 'render_page' ) );
		}

		// Legacy deep links keep working without adding visible menu entries.
		add_submenu_page( '', __( '设置', 'wpdocs' ), __( '设置', 'wpdocs' ), 'manage_options', 'wpdocs-settings', array( self::class, 'render_settings' ) );
		add_submenu_page( '', __( '工具', 'wpdocs' ), __( '工具', 'wpdocs' ), 'manage_options', 'wpdocs-tools', array( self::class, 'render_tools' ) );
		add_submenu_page( '', __( '绑定', 'wpdocs' ), __( '绑定', 'wpdocs' ), 'manage_options', 'wpdocs-bindings', array( self::class, 'render_bindings' ) );
		add_submenu_page( '', __( '跳转', 'wpdocs' ), __( '跳转', 'wpdocs' ), 'manage_options', 'wpdocs-redirects', array( self::class, 'render_redirects' ) );
		add_submenu_page( '', __( '帮助', 'wpdocs' ), __( '帮助', 'wpdocs' ), 'manage_options', 'wpdocs-help', array( self::class, 'render_help' ) );
	}

	public static function render_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( 'settings' === $tab ) {
			self::render_settings();
			return;
		}
		if ( 'tools' === $tab ) {
			self::render_tools();
			return;
		}
		if ( 'help' === $tab ) {
			self::render_help();
			return;
		}
		self::render_status();
	}

	/**
	 * Determine whether the current admin request is a WPDocs page
	 * (standalone settings page, nested under WPCY `<parent>_page_wpdocs`, or legacy slug).
	 */
	public static function is_wpdocs_screen( string $hook ): bool {
		if ( str_contains( $hook, 'wpdocs' ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		return 'wpdocs' === $page || str_starts_with( $page, 'wpdocs-' ) || str_starts_with( $page, 'wpdocs_' );
	}

	public static function assets( string $hook ): void {
		if ( ! self::is_wpdocs_screen( $hook ) ) {
			return;
		}
		if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
			\Wenpai_Admin_Loader::enqueue( array( 'full' => true ) );
		}
		$css = WPDOCS_DIR . 'assets/admin/admin.css';
		$js         = WPDOCS_DIR . 'assets/admin/admin.js';
		$suggest_js = WPDOCS_DIR . 'assets/admin/admin-suggest.js';
		wp_enqueue_style(
			'wpdocs-admin',
			WPDOCS_URL . 'assets/admin/admin.css',
			array( 'wenpai-admin-ui' ),
			is_readable( $css ) ? (string) filemtime( $css ) : WPDOCS_VERSION
		);
		wp_enqueue_script(
			'wpdocs-admin-suggest',
			WPDOCS_URL . 'assets/admin/admin-suggest.js',
			array( 'wenpai-admin-ui' ),
			is_readable( $suggest_js ) ? (string) filemtime( $suggest_js ) : WPDOCS_VERSION,
			true
		);
		wp_enqueue_script(
			'wpdocs-admin',
			WPDOCS_URL . 'assets/admin/admin.js',
			array( 'wenpai-admin-ui', 'wpdocs-admin-suggest' ),
			is_readable( $js ) ? (string) filemtime( $js ) : WPDOCS_VERSION,
			true
		);
		wp_localize_script(
			'wpdocs-admin',
			'wpdocsAdmin',
			array(
				'root'  => esc_url_raw( rest_url( 'wpdocs/v1' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/** @return array<string,mixed> */
	private static function shell_args( string $current ): array {
		$icon    = static function ( string $name ): string {
			return View::icon( $name );
		};
		$display = class_exists( Suite::class ) ? Suite::display() : array(
			'brand'        => __( '文派文档', 'wpdocs' ),
			'plugin_name'  => 'WPDocs',
			'docs_url'     => 'https://wpcy.com/document',
			'feedback_url' => 'https://wpcy.com/support',
			'whitelabel'   => false,
			'hide_links'   => false,
		);
		$mark    = '<svg viewBox="0 0 28 28" width="28" height="28" aria-hidden="true"><path fill="currentColor" d="M8 3.5h7.4L21.5 9.6V23a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 23V5A1.5 1.5 0 0 1 8 3.5zm7.2 1.3v5.1h5.1z"/></svg>';

		return array(
			'slug'               => 'wpdocs',
			'name'               => (string) ( $display['brand'] ?? __( '文派文档', 'wpdocs' ) ),
			'mark_html'          => $mark,
			'home_url'           => self::url( 'overview' ),
			'current'            => $current,
			'row_icon_style'     => 'bare',
			'tabs'               => array(
				array(
					'id'        => 'overview',
					'label'     => __( '概览', 'wpdocs' ),
					'url'       => self::url( 'overview' ),
					'icon_html' => $icon( 'status' ),
				),
				array(
					'id'        => 'settings',
					'label'     => __( '设置', 'wpdocs' ),
					'url'       => self::url( 'settings' ),
					'icon_html' => $icon( 'settings' ),
				),
				array(
					'id'        => 'tools',
					'label'     => __( '工具', 'wpdocs' ),
					'url'       => self::url( 'tools' ),
					'icon_html' => $icon( 'tools' ),
				),
			),
			'help_url'           => self::url( 'help' ),
			'help_label'         => __( '帮助', 'wpdocs' ),
			'help_icon_html'     => $icon( 'help' ),
			'feedback_url'       => (string) ( $display['feedback_url'] ?? '' ),
			'feedback_label'     => __( '反馈', 'wpdocs' ),
			'feedback_icon_html' => $icon( 'feedback' ),
			'version'            => (string) ( $display['plugin_name'] ?? 'WPDocs' ) . ' ' . WPDOCS_VERSION,
			'doc_url'            => (string) ( $display['docs_url'] ?? '' ),
			'doc_label'          => __( '使用文档', 'wpdocs' ),
			'whitelabel'         => ! empty( $display['whitelabel'] ),
		);
	}

	private static function open_shell( string $current ): void {
		$args = self::shell_args( $current );
		if ( class_exists( 'Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::open( $args );
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( '文派文档', 'wpdocs' ) . '</h1>';
	}

	private static function close_shell( string $current = 'status' ): void {
		$args = self::shell_args( $current );
		if ( class_exists( 'Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::close( $args );
			return;
		}
		echo '</div>';
	}

	public static function render_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Strictly read cached snapshot on GET render: zero synchronous remote HTTP calls.
		$st = HttpSource::cached_status();
		self::open_shell( 'overview' );
		include WPDOCS_DIR . 'src/Admin/views/status.php';
		self::close_shell( 'overview' );
	}





	/** @return string bindings|redirects|sync */
	private static function tools_section(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$s = isset( $_GET['section'] ) ? sanitize_key( (string) wp_unslash( $_GET['section'] ) ) : '';
		// Legacy ?section=git → sync (Git actions live on sync now).
		if ( 'git' === $s ) {
			return 'sync';
		}
		if ( in_array( $s, array( 'bindings', 'redirects', 'sync' ), true ) ) {
			return $s;
		}
		return 'bindings';
	}

	public static function render_tools(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::render_tools_section( self::tools_section() );
	}

	public static function render_bindings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::render_tools_section( 'bindings' );
	}

	public static function render_redirects(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::render_tools_section( 'redirects' );
	}

	private static function render_tools_section( string $section ): void {
		$items    = null;
		$filter   = '';
		$remote   = array();
		$per_page = 20;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$offset   = ( $paged - 1 ) * $per_page;
		if ( 'bindings' === $section ) {
			$bind_total = BindRepo::count();
			$items      = BindRepo::list( $per_page, $offset );
			$remote     = RemoteMeta::cached_for_rows( is_array( $items ) ? $items : array() );
		} elseif ( 'redirects' === $section ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$filter         = isset( $_GET['filter'] ) ? sanitize_key( (string) wp_unslash( $_GET['filter'] ) ) : '';
			$redir_total    = RedirectRepo::count();
			$redir_filtered = RedirectRepo::count( $filter );
			$items          = RedirectRepo::list( $filter, $per_page, $offset );
		} elseif ( 'sync' === $section ) {
			$s   = Settings::raw();
			$cat = Settings::is_configured() ? Catalog::cached() : null;
			$log   = Legacy::get_option( 'wpdocs_log', array() );
			$log   = is_array( $log ) ? array_reverse( $log ) : array();
		}

		ob_start();
		View::subnav(
			$section,
			array(
				array(
					'id'    => 'bindings',
					'label' => __( '绑定', 'wpdocs' ),
					'url'   => self::url( 'tools', 'bindings' ),
				),
				array(
					'id'    => 'redirects',
					'label' => __( '跳转', 'wpdocs' ),
					'url'   => self::url( 'tools', 'redirects' ),
				),
				array(
					'id'    => 'sync',
					'label' => __( '同步', 'wpdocs' ),
					'url'   => self::url( 'tools', 'sync' ),
				),
			)
		);
		$sub = ob_get_clean();

		$titles = array(
			'bindings'  => array( __( '绑定', 'wpdocs' ), __( '文章对到文档页。', 'wpdocs' ) ),
			'redirects' => array( __( '跳转', 'wpdocs' ), __( '旧路径 301 / 410。', 'wpdocs' ) ),
			'sync'      => array( __( '同步', 'wpdocs' ), __( '按当前来源更新索引、导入或拉取仓库。', 'wpdocs' ) ),
		);
		$title = $titles[ $section ][0] ?? __( '工具', 'wpdocs' );
		$lede  = $titles[ $section ][1] ?? '';

		self::open_shell( 'tools' );
		View::page_head( $title, $lede, $sub );
		View::saved_notice();
		View::error_notice();

		$wpdocs_embed = true; // views skip their own page_head.
		if ( 'bindings' === $section ) {
			include WPDOCS_DIR . 'src/Admin/views/bindings.php';
		} elseif ( 'redirects' === $section ) {
			include WPDOCS_DIR . 'src/Admin/views/redirects.php';
		} else {
			include WPDOCS_DIR . 'src/Admin/views/sync.php';
		}
		self::close_shell( 'tools' );
	}

	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Settings::raw();
		$books = self::books_list();
		self::open_shell( 'settings' );
		include WPDOCS_DIR . 'src/Admin/views/settings.php';
		self::close_shell( 'settings' );
	}

	/**
	 * Books list for settings checkgroup: cached; remote fetch only on miss/expiry.
	 * Books change rarely, so the TTL is long; a settings save marks it stale.
	 *
	 * @return array<string,mixed>|\WP_Error|null
	 */
	private static function books_list() {
		if ( ! Settings::is_configured() ) {
			return null;
		}
		$hit = Client::peek( 'admin-books' );
		if ( $hit && isset( $hit['d'] ) && is_array( $hit['d'] ) ) {
			return $hit['d'];
		}
		$cat = Catalog::cached();
		if ( is_array( $cat ) && ! empty( $cat['books'] ) && is_array( $cat['books'] ) ) {
			return array( 'data' => array_values( $cat['books'] ) );
		}
		return null;
	}

	public static function render_help(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::open_shell( 'help' );
		include WPDOCS_DIR . 'src/Admin/views/help.php';
		self::close_shell( 'help' );
	}

	/** @param array<string,string> $cols */
	public static function post_column( array $cols ): array {
		$cols['wpdocs_bind'] = __( '文档绑定', 'wpdocs' );
		return $cols;
	}

	public static function post_column_content( string $col, int $post_id ): void {
		if ( 'wpdocs_bind' !== $col ) {
			return;
		}
		static $map = null;
		if ( null === $map ) {
			$map = array();
			foreach ( BindRepo::list( 500 ) as $r ) {
				$map[ (int) $r->wp_post_id ] = $r;
			}
		}
		$row = $map[ $post_id ] ?? null;
		if ( ! $row ) {
			echo '—';
			return;
		}
		echo esc_html( $row->docs_book_slug . '/' . $row->docs_page_slug );
	}
}
