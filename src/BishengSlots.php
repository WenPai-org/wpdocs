<?php
/**
 * Zero-lock-in helpers for Bisheng Open Plugin Editable Contract v1.0.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

defined( 'ABSPATH' ) || exit;

/** Resolve a text or richtext slot with local `{token}` fallback when Bisheng is inactive. */
function wpdocs_slot_text( string $key, string $default, array $tokens = array() ): string {
	$args = $tokens ? array( 'tokens' => $tokens ) : array();
	$val  = function_exists( 'apply_filters' ) ? (string) apply_filters( 'bisheng_slot_text', $default, 'wpdocs', $key, $args ) : $default;
	$live = function_exists( 'has_filter' ) && false !== has_filter( 'bisheng_slot_text' );
	if ( ! $live && $tokens && false !== strpos( $val, '{' ) ) {
		$repl = array();
		foreach ( $tokens as $tk => $tv ) {
			if ( is_string( $tk ) && '' !== $tk ) {
				$repl[ '{' . $tk . '}' ] = (string) $tv;
			}
		}
		$val = $repl ? strtr( $val, $repl ) : $val;
	}
	return $val;
}

/** Resolve a `{ text, url }` link slot via WordPress native filters. */
function wpdocs_slot_link( string $key, string $text, string $url, array $args = array() ): array {
	$base = array( 'text' => $text, 'url' => $url );
	$res  = function_exists( 'apply_filters' ) ? apply_filters( 'bisheng_slot_link', $base, 'wpdocs', $key, $args ) : $base;
	return array(
		'text' => is_array( $res ) && isset( $res['text'] ) && is_string( $res['text'] ) ? $res['text'] : $text,
		'url'  => is_array( $res ) && isset( $res['url'] ) && is_string( $res['url'] ) && '' !== $res['url'] ? $res['url'] : $url,
	);
}

/** Emit edit-mode slot binding attributes (empty string on anonymous front-end visits). */
function wpdocs_slot_attrs( string $key, string $default = '', array $args = array() ): string {
	if ( ! function_exists( 'apply_filters' ) ) {
		return '';
	}
	if ( '' !== $default && ! isset( $args['default'] ) ) {
		$args['default'] = $default;
	}
	return (string) apply_filters( 'bisheng_slot_attrs', '', 'wpdocs', $key, $args );
}

/** Resolve a static editorial HTML `region` slot. */
function wpdocs_slot_region( string $key, string $default_html, array $args = array() ): string {
	return function_exists( 'apply_filters' ) ? (string) apply_filters( 'bisheng_slot_region', $default_html, 'wpdocs', $key, $args ) : $default_html;
}

/** Emit edit-mode `region` binding attributes (empty string on anonymous visits). */
function wpdocs_region_attrs( string $key, array $args = array() ): string {
	return function_exists( 'apply_filters' ) ? (string) apply_filters( 'bisheng_region_attrs', '', 'wpdocs', $key, $args ) : '';
}

/** PSR-4 facade and `js_dict` override bridge for `wpdocs`. */
final class BishengSlots {
	public const SLUG = 'wpdocs';

	public static function text( string $key, string $default, array $tokens = array() ): string { return wpdocs_slot_text( $key, $default, $tokens ); }
	public static function link( string $key, string $text, string $url, array $args = array() ): array { return wpdocs_slot_link( $key, $text, $url, $args ); }
	public static function attrs( string $key, string $default = '', array $args = array() ): string { return wpdocs_slot_attrs( $key, $default, $args ); }
	public static function region( string $key, string $default_html, array $args = array() ): string { return wpdocs_slot_region( $key, $default_html, $args ); }
	public static function region_attrs( string $key, array $args = array() ): string { return wpdocs_region_attrs( $key, $args ); }

	/** @return array<string,string> */
	public static function js_defaults(): array {
		return array(
			'js.block_title'              => '文派文档评论',
			'js.block_description'        => '嵌入关联至指定青册文档页的社区讨论区。',
			'js.block_instructions_bound' => '已关联：{page}。前台将显示该文档页的讨论区。',
			'js.block_instructions_empty' => '填写文档页 ID 或页面链接；留空则自动关联当前文章对应的文档页。',
			'js.block_field_label'        => '页面 ID 或链接',
			'js.block_field_example'      => '例如 123，或 https://docs.cocobook.com/books/guide/page/intro',
			'js.comments_offline_hint'    => '评论组件暂时未能加载，请稍后刷新页面或直接访问文档社区参与交流。',
		);
	}

	/** @return array<string,string> */
	public static function js_dict(): array {
		$defaults = self::js_defaults();
		$raw      = function_exists( 'apply_filters' ) ? apply_filters( 'bisheng_get_plugin_overrides', $defaults, self::SLUG ) : $defaults;
		foreach ( is_array( $raw ) ? $raw : array() as $k => $v ) {
			if ( isset( $defaults[ $k ] ) && is_string( $v ) && '' !== $v ) {
				$defaults[ $k ] = $v;
			}
		}
		return $defaults;
	}
}
