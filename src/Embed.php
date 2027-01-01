<?php
/**
 * Embeds: [cocobook_comments] / [wpdocs_comments] shortcodes, the
 * cocobook-docs/comments dynamic block, and non-invasive Bisheng slot bridge
 * for embedded [giw_edit_link].
 *
 * @package Wpdocs
 */

namespace Wpdocs;

use Wpdocs\Redirect\Path;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/BishengSlots.php';

final class Embed {

	const SHORTCODE = 'cocobook_comments';
	const BLOCK     = 'cocobook-docs/comments';
	const HANDLE    = 'wpdocs-comments-block';

	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_shortcode( 'wpdocs_comments', array( self::class, 'shortcode' ) );
		add_filter( 'do_shortcode_tag', array( self::class, 'filter_giw_edit_link' ), 10, 3 );
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/** Dynamic block with a no-build editor script and Bisheng js_dict localization. */
	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/comments-block.js', WPDOCS_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor' ),
			WPDOCS_VERSION,
			true
		);
		if ( function_exists( 'wp_localize_script' ) ) {
			wp_localize_script( self::HANDLE, 'WpdocsCommentsCopy', BishengSlots::js_dict() );
		}
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 2,
				'editor_script'   => self::HANDLE,
				'attributes'      => array(
					'page' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'supports'        => array(
					'html'     => false,
					'multiple' => false,
				),
				'render_callback' => array( self::class, 'render_block' ),
			)
		);
	}

	/**
	 * [cocobook_comments page="123|https://docs/.../page/slug" title="" url=""]
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'page'  => '',
				'title' => '',
				'url'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render( (string) $atts['page'], (string) $atts['title'], (string) $atts['url'] );
	}

	/**
	 * @param array<string,mixed> $attrs Block attributes.
	 */
	public static function render_block( $attrs ): string {
		return self::render( (string) ( $attrs['page'] ?? '' ) );
	}

	/**
	 * Resolve the page and print the mount.
	 *
	 * @param string $page  Page ID or CocoBook URL; empty = this post's page.
	 * @param string $title Title for notifications; default = post title.
	 * @param string $url   Discussion URL; default = post permalink.
	 */
	public static function render( string $page, string $title = '', string $url = '' ): string {
		if ( is_admin() || is_feed() || ! Settings::comments_enabled() ) {
			return '';
		}
		$id = self::resolve_page( $page );
		if ( $id <= 0 ) {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return '';
			}
			$def_notice = __( '青册文档评论：尚未关联文档页，请填写页面 ID 或链接（仅编辑可见）。', 'wpdocs' );
			$notice     = wpdocs_slot_text( 'comments_unbound_notice', $def_notice );
			$attrs      = wpdocs_slot_attrs( 'comments_unbound_notice', $def_notice );
			return '<p class="wpdocs-notice"' . $attrs . '>' . esc_html( $notice ) . '</p>';
		}
		$post  = get_post();
		$title = '' !== $title ? $title : ( $post ? wp_strip_all_tags( get_the_title( $post ) ) : '' );
		$url   = '' !== $url ? $url : ( $post ? (string) get_permalink( $post ) : '' );
		return Frontend::mount_for_page( $id, $title, $url );
	}

	/**
	 * Non-invasive Bisheng slot wiring for embedded `[giw_edit_link]` shortcode
	 * without modifying upstream `lib/git-it-write/includes/shortcodes.php`.
	 *
	 * @param string              $output Shortcode HTML output.
	 * @param string              $tag    Shortcode tag name.
	 * @param array<string,mixed> $attr   Raw shortcode attributes.
	 */
	public static function filter_giw_edit_link( $output, $tag, $attr ): string {
		$html = (string) $output;
		if ( 'giw_edit_link' !== $tag || '' === $html ) {
			return $html;
		}
		if ( is_array( $attr ) && isset( $attr['text'] ) && '' !== trim( (string) $attr['text'] ) ) {
			return $html;
		}
		$default = 'Edit this page';
		$label   = wpdocs_slot_text( 'git_edit_link_label', $default );
		$attrs   = wpdocs_slot_attrs( 'git_edit_link_label', $default );
		if ( $label === $default && '' === $attrs ) {
			return $html;
		}
		if ( '' !== $attrs ) {
			$html = (string) preg_replace( '/(<a\b[^>]*\bclass="giw-edit_link"[^>]*?)>/', '$1' . $attrs . '>', $html, 1 );
		}
		if ( $label !== $default ) {
			$pos = strrpos( $html, $default . '</a>' );
			if ( false !== $pos ) {
				$html = substr_replace( $html, esc_html( $label ) . '</a>', $pos, strlen( $default . '</a>' ) );
			}
		}
		return $html;
	}

	/**
	 * @param string $page Page ID or URL; empty = current post's catalog entry.
	 */
	public static function resolve_page( string $page ): int {
		$page = trim( $page );
		if ( '' !== $page ) {
			return (int) Path::page_id_from( $page );
		}
		$post = get_post();
		if ( ! $post ) {
			return 0;
		}
		$entry = Frontend::entry_for( $post );
		if ( ! $entry ) {
			$entry = Catalog::for_post( $post );
		}
		return is_array( $entry ) ? (int) ( $entry['id'] ?? 0 ) : 0;
	}
}
