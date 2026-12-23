<?php
/**
 * WPMind ecosystem integration (GEO llms.txt, Markdown Feed, module registry).
 *
 * Soft integration only: if WPMind is not installed or active, WordPress simply
 * never invokes these filters and WPDocs incurs zero overhead or errors.
 *
 * @package Wpdocs
 */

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

/**
 * Connects WPDocs to WPMind GEO (`llms.txt` & Markdown Feed) and ecosystem status.
 *
 * @since 0.3.1
 */

require_once __DIR__ . '/WPMindMarkdownTrait.php';
require_once __DIR__ . '/WPMindDocsTrait.php';

final class WPMind {
	use WPMindMarkdownTrait;
	use WPMindDocsTrait;

	/** Default maximum number of documentation links exported to llms.txt. */
	public const LLMS_MAX_ITEMS = 50;

	/** Post meta keys that may hold raw Markdown source for a doc post. */
	private const RAW_MARKDOWN_META_KEYS = array(
		'_wpdocs_raw_markdown',
		'_wpdocs_markdown',
		'_giw_raw_markdown',
	);

	/** Post meta keys that mark a post as managed/imported by WPDocs or Git it Write. */
	private const DOC_MARKER_META_KEYS = array(
		'_wpdocs_raw_markdown',
		'_wpdocs_markdown',
		'_giw_raw_markdown',
		'_wpdocs_imported_from',
		'github_url',
		'_source_url',
	);

	/** Generic WordPress post types that are only treated as docs when bound or marked. */
	private const GENERIC_POST_TYPES = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item' );

	/** @var bool */
	private static bool $registered = false;

	/**
	 * Register WPMind integration filters (idempotent).
	 */
	public static function register(): void {
		if ( self::$registered || ! function_exists( 'add_filter' ) ) {
			return;
		}
		self::$registered = true;

		add_filter( 'wpmind_llms_txt_sections', array( self::class, 'filter_llms_txt_sections' ), 20, 2 );
		add_filter( 'wpmind_raw_markdown_for_post', array( self::class, 'filter_raw_markdown_for_post' ), 20, 2 );
		add_filter( 'wpmind_ecosystem_integrations', array( self::class, 'filter_ecosystem_integrations' ), 20, 2 );
	}

	/**
	 * Reset registration guard (for unit tests).
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Filter `wpmind_llms_txt_sections`: append a structured documentation section.
	 *
	 * Matches WPMind `LlmsTxtGenerator::render_structured_section()` schema:
	 * `['title' => string, 'items' => [['title' => string, 'url' => string, 'desc' => string], ...]]`.
	 *
	 * @param mixed  $sections Existing llms.txt sections.
	 * @param string $mode     Generation mode (e.g. 'default', 'full').
	 * @return array<string,mixed>
	 */
	/**
	 * Whether WPMind AI docs summary/QA and llms.txt sync is enabled in settings.
	 */
	public static function is_ai_docs_enabled(): bool {
		if ( class_exists( Settings::class, false ) ) {
			return Settings::wpmind_ai_docs_enabled();
		}
		return true;
	}

	public static function filter_llms_txt_sections( $sections, string $mode = 'default' ): array {
		$sections = is_array( $sections ) ? $sections : array();
		if ( ! self::is_ai_docs_enabled() ) {
			return $sections;
		}

		$limit = self::LLMS_MAX_ITEMS;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_limit = (int) apply_filters( 'wpdocs_wpmind_llms_max_items', $limit, $mode );
			if ( $filtered_limit > 0 ) {
				$limit = $filtered_limit;
			}
		}

		$items = self::collect_llms_items( $limit );
		if ( empty( $items ) ) {
			return $sections;
		}

		$sections['wpdocs'] = array(
			'title' => __( 'Documentation', 'wpdocs' ),
			'items' => $items,
		);

		return $sections;
	}

	/**
	 * Filter `wpmind_raw_markdown_for_post`: return raw or clean Markdown for WPDocs posts.
	 *
	 * Non-doc posts are returned untouched (`$raw`) so WPMind's default pipeline runs as usual.
	 *
	 * @param mixed $raw  Existing raw Markdown string or null.
	 * @param mixed $post Post object (`\WP_Post` or compatible object).
	 * @return mixed
	 */
	public static function filter_raw_markdown_for_post( $raw, $post ) {
		if ( ! self::is_ai_docs_enabled() ) {
			return $raw;
		}
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			return $raw;
		}
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $raw;
		}

		$post_id = (int) $post->ID;

		// 1. Explicit raw Markdown stored in post meta always wins.
		$meta_md = self::read_raw_markdown_meta( $post_id );
		if ( null !== $meta_md ) {
			return $meta_md;
		}

		// Check whether this post belongs to WPDocs before doing any conversion.
		$cocobook_page_id = self::resolve_cocobook_page_id( $post );
		$is_doc           = $cocobook_page_id > 0 || self::is_marked_doc_post( $post );
		if ( ! $is_doc ) {
			return $raw;
		}

		// 2. Local Git Markdown file when safely located under configured git_base_directory.
		$local_md = self::read_local_git_markdown( $post_id );
		if ( null !== $local_md ) {
			return $local_md;
		}

		// 3. CocoBook / BookStack page (prefer native `markdown`, fallback to cleaned `html`).
		if ( $cocobook_page_id > 0 && self::settings_configured() ) {
			$remote_md = self::read_cocobook_markdown( $cocobook_page_id );
			if ( null !== $remote_md ) {
				return $remote_md;
			}
		}

		// 4. Clean Markdown conversion of the doc post's own content.
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		$md      = self::html_to_markdown( $content );
		if ( '' !== $md ) {
			return $md;
		}

		return $raw;
	}

	/**
	 * Filter `wpmind_ecosystem_integrations`: register or enrich the WPDocs entry in place.
	 *
	 * @param mixed $items     Existing ecosystem integration entries.
	 * @param mixed $by_caller Usage stats keyed by caller slug.
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter_ecosystem_integrations( $items, $by_caller = array() ): array {
		$items     = is_array( $items ) ? array_values( $items ) : array();
		$by_caller = is_array( $by_caller ) ? $by_caller : array();

		$context = array(
			'version'      => defined( 'WPDOCS_VERSION' ) ? (string) WPDOCS_VERSION : '',
			'settings_url' => self::settings_url(),
			'content_mode' => self::current_content_mode(),
			'doc_count'    => self::doc_count(),
		);

		$found = false;
		foreach ( $items as $idx => $entry ) {
			if ( is_array( $entry ) && 'wpdocs' === (string) ( $entry['slug'] ?? '' ) ) {
				$items[ $idx ] = self::build_ecosystem_entry( $entry, $by_caller, $context );
				$found         = true;
				break;
			}
		}

		if ( ! $found ) {
			$items[] = self::build_ecosystem_entry( array(), $by_caller, $context );
		}

		return array_values( $items );
	}

	/**
	 * Pure helper to construct/enrich a normalized WPDocs ecosystem entry.
	 *
	 * @param array<string,mixed> $existing  Existing entry if pre-populated by WPMind.
	 * @param array<string,mixed> $by_caller Usage stats keyed by caller slug.
	 * @param array<string,mixed> $context   Live WPDocs context (version, settings_url, content_mode, doc_count).
	 * @return array<string,mixed>
	 */
	public static function build_ecosystem_entry( array $existing, array $by_caller, array $context ): array {
		$caller = isset( $by_caller['wpdocs'] ) && is_array( $by_caller['wpdocs'] )
			? $by_caller['wpdocs']
			: array();

		$doc_count    = max( 0, (int) ( $context['doc_count'] ?? 0 ) );
		$content_mode = (string) ( $context['content_mode'] ?? Settings::CONTENT_COCOBOOK );
		$mode_labels  = array(
			Settings::CONTENT_COCOBOOK => __( '文档站读取', 'wpdocs' ),
			Settings::CONTENT_GIT      => __( 'Git 写入', 'wpdocs' ),
			Settings::CONTENT_KEEP     => __( '保留正文', 'wpdocs' ),
		);
		$mode_label   = $mode_labels[ $content_mode ] ?? $content_mode;

		$desc = $doc_count > 0
			? sprintf(
				/* translators: 1: doc count, 2: content mode label */
				__( '文档库已接入文派心思 GEO（llms.txt / Markdown Feed），当前可导出 %1$d 篇文档（%2$s）。', 'wpdocs' ),
				$doc_count,
				$mode_label
			)
			: sprintf(
				/* translators: %s: content mode label */
				__( '文档库已联动文派心思 GEO（llms.txt / Markdown Feed），当前模式：%s。', 'wpdocs' ),
				$mode_label
			);

		$version = (string) ( $context['version'] ?? '' );
		if ( '' === $version ) {
			$version = (string) ( $existing['version'] ?? '' );
		}

		$settings_url = (string) ( $context['settings_url'] ?? '' );
		if ( '' === $settings_url ) {
			$settings_url = (string) ( $existing['settings_url'] ?? '' );
		}

		$requests = isset( $existing['requests'] )
			? (int) $existing['requests']
			: (int) ( $caller['requests'] ?? 0 );
		$tokens   = isset( $existing['tokens'] )
			? (int) $existing['tokens']
			: (int) ( $caller['tokens'] ?? 0 );

		return array(
			'slug'         => 'wpdocs',
			'name'         => __( '文派文档（WPDocs）', 'wpdocs' ),
			'desc'         => $desc,
			'feature'      => __( 'GEO / 文档库导出', 'wpdocs' ),
			'icon'         => 'doc',
			'version'      => $version,
			'settings_url' => $settings_url,
			'requests'     => $requests,
			'tokens'       => $tokens,
			'doc_count'    => $doc_count,
			'active'       => true,
		);
	}

	/**
	 * Format a single structured llms.txt item (`title`, `url`, `desc`).
	 *
	 * @param string $title   Document title.
	 * @param string $url     Document permalink.
	 * @param string $excerpt Document excerpt or body snippet.
	 * @return array{title:string,url:string,desc:string}|null
	 */
	public static function format_llms_item( string $title, string $url, string $excerpt = '' ): ?array {
		$title = self::collapse_plain_text( $title );
		$url   = trim( $url );
		if ( '' === $title || '' === $url ) {
			return null;
		}

		$desc = self::collapse_plain_text( $excerpt );
		if ( '' !== $desc && self::str_len( $desc ) > 160 ) {
			$desc = rtrim( self::str_sub( $desc, 0, 157 ) ) . '...';
		}

		return array(
			'title' => $title,
			'url'   => $url,
			'desc'  => $desc,
		);
	}
}
