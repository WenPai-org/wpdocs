<?php
/**
 * Markdown conversion and source-reading helpers for WPMind integration.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Integration;

use Wpdocs\Admin\Menu;
use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Catalog;
use Wpdocs\Client;
use Wpdocs\Frontend;
use Wpdocs\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPMindMarkdownTrait {

	/**
	 * Convert HTML or Gutenberg post content to clean Markdown.
	 *
	 * @param string $html Raw HTML or block markup.
	 * @return string Clean Markdown text (empty string if no content).
	 */
	public static function html_to_markdown( string $html ): string {
		$html = trim( $html );
		if ( '' === $html ) {
			return '';
		}

		// Strip WordPress block comments and non-content elements.
		$html = (string) preg_replace( '/<!--\s*\/?wp:[^>]*-->/s', '', $html );
		$html = (string) preg_replace( '#<(script|style|noscript)\b[^>]*>[\s\S]*?</\1>#i', '', $html );
		// Drop BookStack import footnotes ("导入自 ...").
		$html = (string) preg_replace( '#<p[^>]*>\s*(?:<[^>]+>\s*)*导入自[\s\S]*?</p>#u', '', $html );

		// Protect fenced code blocks before inline/block replacements.
		$code_blocks = array();
		$html        = (string) preg_replace_callback(
			'#<pre\b[^>]*>\s*(?:<code\b([^>]*)>)?([\s\S]*?)(?:</code>)?\s*</pre>#i',
			static function ( array $m ) use ( &$code_blocks ): string {
				$attrs = (string) ( $m[1] ?? '' );
				$lang  = '';
				if ( preg_match( '/class=["\'][^"\']*(?:language-|lang-)([a-z0-9_+\-#]+)/i', $attrs, $lm ) ) {
					$lang = strtolower( $lm[1] );
				}
				$code  = html_entity_decode( (string) ( $m[2] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$code  = str_replace( array( "\r\n", "\r" ), "\n", $code );
				$code  = trim( $code, "\n" );
				$token = '@@WPDOCS_CODE_BLOCK_' . count( $code_blocks ) . '@@';
				$code_blocks[ $token ] = "\n\n```{$lang}\n{$code}\n```\n\n";
				return $token;
			},
			$html
		);

		// Inline code (protected from downstream strip_tags).
		$html = (string) preg_replace_callback(
			'#<code\b[^>]*>([\s\S]*?)</code>#i',
			static function ( array $m ) use ( &$code_blocks ): string {
				$text = html_entity_decode( strip_tags( (string) $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
				if ( '' === $text ) {
					return '';
				}
				$token                 = '@@WPDOCS_INLINE_CODE_' . count( $code_blocks ) . '@@';
				$code_blocks[ $token ] = '`' . $text . '`';
				return $token;
			},
			$html
		);

		// Headings h1-h6.
		$html = (string) preg_replace_callback(
			'#<h([1-6])\b[^>]*>([\s\S]*?)</h\1>#i',
			static function ( array $m ): string {
				$level = (int) $m[1];
				$text  = self::collapse_plain_text( (string) $m[2] );
				return '' !== $text ? "\n\n" . str_repeat( '#', $level ) . ' ' . $text . "\n\n" : '';
			},
			$html
		);

		// Horizontal rules.
		$html = (string) preg_replace( '#<hr\b[^>]*\/?>#i', "\n\n---\n\n", $html );

		// Images before links so linked images convert cleanly.
		$html = (string) preg_replace_callback(
			'#<img\b[^>]*>#i',
			static function ( array $m ): string {
				$tag = $m[0];
				$src = '';
				$alt = '';
				if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $tag, $sm ) ) {
					$src = trim( html_entity_decode( $sm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				}
				if ( preg_match( '/\balt=["\']([^"\']*)["\']/i', $tag, $am ) ) {
					$alt = self::collapse_plain_text( $am[1] );
				}
				return '' !== $src ? "![{$alt}]({$src})" : $alt;
			},
			$html
		);

		// Links.
		$html = (string) preg_replace_callback(
			'#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>([\s\S]*?)</a>#i',
			static function ( array $m ): string {
				$href = trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$text = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $m[2] ) ) );
				if ( '' === $text ) {
					return $href;
				}
				return '' !== $href ? "[{$text}]({$href})" : $text;
			},
			$html
		);

		// Strong / emphasis.
		$html = (string) preg_replace( '#<(?:strong|b)\b[^>]*>([\s\S]*?)</(?:strong|b)>#i', '**$1**', $html );
		$html = (string) preg_replace( '#<(?:em|i)\b[^>]*>([\s\S]*?)</(?:em|i)>#i', '*$1*', $html );

		// Blockquotes.
		$html = (string) preg_replace_callback(
			'#<blockquote\b[^>]*>([\s\S]*?)</blockquote>#i',
			static function ( array $m ): string {
				$body  = (string) preg_replace( '#</p>\s*<p\b[^>]*>#i', "\n", $m[1] );
				$body  = (string) preg_replace( '#<br\s*/?>#i', "\n", $body );
				$inner = trim( strip_tags( $body ) );
				if ( '' === $inner ) {
					return '';
				}
				$lines = preg_split( '/\r?\n/', $inner );
				$out   = array();
				foreach ( is_array( $lines ) ? $lines : array() as $line ) {
					$line = trim( $line );
					if ( '' !== $line ) {
						$out[] = '> ' . $line;
					}
				}
				return "\n\n" . implode( "\n", $out ) . "\n\n";
			},
			$html
		);

		// Ordered lists.
		$html = (string) preg_replace_callback(
			'#<ol\b[^>]*>([\s\S]*?)</ol>#i',
			static function ( array $m ): string {
				$idx = 0;
				$out = (string) preg_replace_callback(
					'#<li\b[^>]*>([\s\S]*?)</li>#i',
					static function ( array $li ) use ( &$idx ): string {
						++$idx;
						$text = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $li[1] ) ) );
						return '' !== $text ? "{$idx}. {$text}\n" : '';
					},
					$m[1]
				);
				return "\n\n" . trim( $out ) . "\n\n";
			},
			$html
		);

		// Unordered list items.
		$html = (string) preg_replace_callback(
			'#<li\b[^>]*>([\s\S]*?)</li>#i',
			static function ( array $m ): string {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $m[1] ) ) );
				return '' !== $text ? "- {$text}\n" : '';
			},
			$html
		);

		// Line breaks & block boundaries.
		$html = (string) preg_replace( '#<br\s*/?>#i', "  \n", $html );
		$html = (string) preg_replace( '#</(?:p|div|section|article|ul|table|tr|figure|figcaption)>#i', "\n\n", $html );
		$html = (string) preg_replace( '#<(?:td|th)\b[^>]*>([\s\S]*?)</(?:td|th)>#i', '$1 | ', $html );

		// Strip remaining HTML tags and decode entities.
		$text = strip_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Restore protected fenced code blocks.
		if ( ! empty( $code_blocks ) ) {
			$text = strtr( $text, $code_blocks );
		}

		return self::clean_markdown( $text );
	}

	/**
	 * Strip leading YAML frontmatter (`--- ... ---`) from a raw Markdown document.
	 *
	 * @param string $markdown Raw file contents.
	 */
	public static function strip_frontmatter( string $markdown ): string {
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		$markdown = ltrim( $markdown, "\xEF\xBB\xBF" );
		if ( preg_match( '/\A---\n[\s\S]*?\n---\n*/', $markdown ) ) {
			$markdown = (string) preg_replace( '/\A---\n[\s\S]*?\n---\n*/', '', $markdown, 1 );
		}
		return self::clean_markdown( $markdown );
	}


	/**
	 * Read explicitly stored raw Markdown from post meta.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function read_raw_markdown_meta( int $post_id ): ?string {
		if ( ! function_exists( 'get_post_meta' ) ) {
			return null;
		}
		foreach ( self::RAW_MARKDOWN_META_KEYS as $key ) {
			$val = get_post_meta( $post_id, $key, true );
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				return self::strip_frontmatter( $val );
			}
		}
		return null;
	}

	/**
	 * Read local Markdown file for Git-synced posts if safely inside git_base_directory.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function read_local_git_markdown( int $post_id ): ?string {
		if ( ! function_exists( 'get_post_meta' ) || ! class_exists( Settings::class ) ) {
			return null;
		}
		$source = get_post_meta( $post_id, '_source_url', true );
		if ( ! is_string( $source ) || '' === trim( $source ) ) {
			return null;
		}
		$base_dir = (string) Settings::get( 'git_base_directory' );
		if ( '' === trim( $base_dir ) ) {
			return null;
		}
		$real_base = realpath( $base_dir );
		$real_file = realpath( $source );
		if ( false === $real_base || false === $real_file || ! is_file( $real_file ) || ! is_readable( $real_file ) ) {
			return null;
		}
		$base_prefix = rtrim( $real_base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
		if ( 0 !== strpos( $real_file, $base_prefix ) ) {
			return null;
		}
		if ( ! preg_match( '/\.md$/i', $real_file ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_get_contents( $real_file );
		if ( ! is_string( $contents ) || '' === trim( $contents ) ) {
			return null;
		}
		$md = self::strip_frontmatter( $contents );
		return '' !== $md ? $md : null;
	}

	/**
	 * Fetch Markdown from a linked CocoBook / BookStack page.
	 *
	 * @param int $page_id BookStack page ID.
	 */
	private static function read_cocobook_markdown( int $page_id ): ?string {
		if ( $page_id < 1 || ! class_exists( Catalog::class ) ) {
			return null;
		}
		try {
			$page = Catalog::page( $page_id );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_array( $page ) ) {
			return null;
		}
		if ( ! empty( $page['markdown'] ) && is_string( $page['markdown'] ) ) {
			$md = self::clean_markdown( $page['markdown'] );
			if ( '' !== $md ) {
				return $md;
			}
		}
		if ( ! empty( $page['html'] ) && is_string( $page['html'] ) ) {
			$md = self::html_to_markdown( $page['html'] );
			if ( '' !== $md ) {
				return $md;
			}
		}
		return null;
	}

	/**
	 * Resolve linked CocoBook page ID for a post (0 if not linked).
	 *
	 * @param object $post Post object.
	 */
	private static function resolve_cocobook_page_id( object $post ): int {
		$post_id = (int) ( $post->ID ?? 0 );
		if ( $post_id < 1 ) {
			return 0;
		}

		// 1. Live Frontend decision (handles catalog tags + bindings + rollout scope).
		if ( class_exists( Frontend::class ) && $post instanceof \WP_Post ) {
			try {
				$entry = Frontend::entry_for( $post );
				if ( is_array( $entry ) && ! empty( $entry['id'] ) ) {
					return (int) $entry['id'];
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		// 2. Active binding row directly (covers keep mode / direct lookups).
		if ( self::bindings_available() ) {
			try {
				$row = BindRepo::find_by_post( $post_id );
				if ( $row && 'active' === (string) ( $row->status ?? '' ) && ! empty( $row->docs_page_id ) ) {
					return (int) $row->docs_page_id;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		// 3. One-shot CocoBook import marker (`cocobook:{page_id}`).
		if ( function_exists( 'get_post_meta' ) ) {
			$imported = get_post_meta( $post_id, '_wpdocs_imported_from', true );
			if ( is_string( $imported ) && preg_match( '/^cocobook:(\d+)$/', trim( $imported ), $m ) ) {
				return (int) $m[1];
			}
		}

		return 0;
	}

	/** Collapse HTML / whitespace into a clean single-line string. */
	private static function collapse_plain_text( string $text ): string {
		$text = strip_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	/** Normalize line endings and excessive blank lines in Markdown. */
	private static function clean_markdown( string $markdown ): string {
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		$markdown = (string) preg_replace( "/\n{3,}/", "\n\n", $markdown );
		return trim( $markdown );
	}

	/** Multibyte-safe string length. */
	private static function str_len( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/** Multibyte-safe substring. */
	private static function str_sub( string $text, int $start, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, $start, $length, 'UTF-8' ) : substr( $text, $start, $length );
	}
}
