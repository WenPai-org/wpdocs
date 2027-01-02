<?php
/**
 * Offline unit & contract verification for Bisheng Open Plugin Editable Contract v1.0 in wpdocs.
 *
 * Verifies:
 *  1. bisheng.json v1.0 schema integrity, zero banned UI terms, and BishengSlots <= 110L line cap.
 *  2. Zero Bisheng_* hard class dependencies and zero errors when Bisheng is deactivated.
 *  3. Anonymous front-end rendering emits 0 `data-bs-bind` / `data-bs-default` attributes while applying overrides and `{date}` token interpolation.
 *  4. Authorized front-end edit mode (`?bisheng_edit=1`) emits exact `data-bs-bind` attributes for all server text/region slots, preserves `{date}` un-flattened, and keeps `data-bs-preserve="1"` on the dynamic comments stream.
 *  5. Non-invasive `[giw_edit_link]` bridge and `js_dict` (`WpdocsCommentsCopy` / `WpdocsCommentsI18n`) localization.
 *
 * Run:
 *   php tests/BishengContractTest.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

// Mirror WordPress core (wp-settings.php), which sets UTC before mysql2date/gmdate calls.
date_default_timezone_set( 'UTC' );

$wpdocs_root = dirname( __DIR__ );
define( 'ABSPATH', $wpdocs_root . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/wpdocs-bs-contract-wp-content' );
define( 'WPDOCS_VERSION', '0.4.0' );
define( 'WPDOCS_FILE', $wpdocs_root . '/wpdocs.php' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['bs_test_filters']   = array();
$GLOBALS['bs_test_localized'] = array();
$GLOBALS['bs_test_can_edit']  = true;
$GLOBALS['bs_test_options']   = array(
	'date_format'     => 'Y-m-d',
	'comment_order'   => 'asc',
	'wpdocs_settings' => array(
		'base_url'     => 'https://docs.cocobook.com',
		'bff_url'      => 'https://comments.cyberforums.com',
		'content_mode' => 'cocobook',
		'mode'         => 'all',
		'comments'     => true,
	),
);

class WP_Error {
	public string $code;
	public string $message;

	public function __construct( string $code = '', string $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code(): string {
		return $this->code;
	}
}

class WP_Post {
	public int $ID              = 42;
	public string $post_title   = '快速上手青册文档';
	public string $post_name    = 'getting-started';
	public string $post_status  = 'publish';
	public string $post_type    = 'page';
	public string $post_content = '[cocobook_comments page="108"]';
}

function add_filter( string $hook, $cb, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['bs_test_filters'][ $hook ][] = array(
		'cb'            => $cb,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}

function has_filter( string $hook ) {
	return ! empty( $GLOBALS['bs_test_filters'][ $hook ] );
}

function apply_filters( string $hook, $value, ...$args ) {
	foreach ( $GLOBALS['bs_test_filters'][ $hook ] ?? array() as $row ) {
		$slice = array_slice( $args, 0, max( 0, (int) $row['accepted_args'] - 1 ) );
		$value = ( $row['cb'] )( $value, ...$slice );
	}
	return $value;
}

function add_action( string $hook, $cb, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter( $hook, $cb, $priority, $accepted_args );
}
function add_shortcode( string $tag, $cb ): void {
	unset( $tag, $cb );
}
function shortcode_atts( array $pairs, array $atts ): array {
	return array_merge( $pairs, array_intersect_key( $atts, $pairs ) );
}
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}
function esc_html__( string $text, string $domain = 'default' ): string {
	return esc_html( __( $text, $domain ) );
}
function esc_attr__( string $text, string $domain = 'default' ): string {
	return esc_attr( __( $text, $domain ) );
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( string $url ): string {
	return htmlspecialchars( trim( $url ), ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( string $url ): string {
	return trim( $url );
}
function wp_kses_post( string $html ): string {
	return $html;
}
function wp_strip_all_tags( string $text ): string {
	return strip_tags( $text );
}
function untrailingslashit( string $v ): string {
	return rtrim( $v, '/\\' );
}
function trailingslashit( string $v ): string {
	return rtrim( $v, '/\\' ) . '/';
}
function is_multisite(): bool {
	return false;
}
function is_admin(): bool {
	return false;
}
function is_feed(): bool {
	return false;
}
function current_user_can( string $cap ): bool {
	return 'edit_posts' === $cap && ! empty( $GLOBALS['bs_test_can_edit'] );
}
function get_option( string $name, $default = false ) {
	return $GLOBALS['bs_test_options'][ $name ] ?? $default;
}
function update_option( string $name, $value, $autoload = null ): bool {
	unset( $autoload );
	$GLOBALS['bs_test_options'][ $name ] = $value;
	return true;
}
function get_post( $post = null ): ?WP_Post {
	return $post instanceof WP_Post ? $post : new WP_Post();
}
function get_the_title( $post = null ): string {
	$p = get_post( $post );
	return $p ? $p->post_title : '';
}
function get_permalink( $post = null ): string {
	unset( $post );
	return 'https://wpcy.com/document/getting-started';
}
function get_date_from_gmt( string $gmt ): string {
	return $gmt;
}
function mysql2date( string $fmt, string $date ): string {
	return gmdate( $fmt, (int) strtotime( $date ) );
}
function plugins_url( string $rel = '' ): string {
	return 'https://wpcy.com/wp-content/plugins/wpdocs/' . ltrim( $rel, '/' );
}
function wp_enqueue_style( string $handle, string $src = '' ): void {
	unset( $handle, $src );
}
function wp_register_script( string $handle, string $src = '' ): void {
	unset( $handle, $src );
}
function wp_enqueue_script( string $handle, string $src = '' ): void {
	unset( $handle, $src );
}
function wp_localize_script( string $handle, string $object_name, array $l10n ): bool {
	$GLOBALS['bs_test_localized'][ $handle ][ $object_name ] = $l10n;
	return true;
}
function wp_add_inline_script( string $handle, string $data, string $pos = 'after' ): bool {
	$GLOBALS['bs_test_localized'][ $handle ][ 'inline_' . $pos ] = $data;
	return true;
}
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}
function sanitize_key( string $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}
function sanitize_title( string $title ): string {
	return strtolower( trim( $title ) );
}
function absint( $val ): int {
	return abs( (int) $val );
}
function wp_salt( string $scheme = 'auth' ): string {
	return 'bs-contract-unit-salt-' . $scheme;
}
function wp_next_scheduled( string $hook ) {
	unset( $hook );
	return false;
}
function wp_schedule_single_event( int $ts, string $hook ): bool {
	unset( $ts, $hook );
	return true;
}
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}
function get_transient( string $name ) {
	unset( $name );
	return array(
		'pages' => array(),
		'by_id' => array(),
	);
}
function register_block_type( string $name, array $args ): array {
	$GLOBALS['bs_test_block'][ $name ] = $args;
	return $args;
}

require_once $wpdocs_root . '/src/Compat/Legacy.php';
require_once $wpdocs_root . '/src/Cache.php';
require_once $wpdocs_root . '/src/Settings.php';
require_once $wpdocs_root . '/src/Client.php';
require_once $wpdocs_root . '/src/Catalog.php';
require_once $wpdocs_root . '/src/Redirect/Path.php';
require_once $wpdocs_root . '/src/BishengSlots.php';
require_once $wpdocs_root . '/src/Frontend.php';
require_once $wpdocs_root . '/src/Embed.php';

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
		echo "ok {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL {$label}\n" );
	}
};

// 1. Line cap, manifest structure, and zero banned words / hard dependencies.
$slots_lines = count( file( $wpdocs_root . '/src/BishengSlots.php' ) ?: array() );
$assert( $slots_lines > 0 && $slots_lines <= 110, "src/BishengSlots.php line count ({$slots_lines}) <= 110" );

$manifest_raw = (string) file_get_contents( $wpdocs_root . '/bisheng.json' );
$manifest     = json_decode( $manifest_raw, true );
$assert( is_array( $manifest ) && 1 === ( $manifest['schemaVersion'] ?? 0 ), 'bisheng.json declares schemaVersion: 1' );
$assert( 'wpdocs' === ( $manifest['plugin']['slug'] ?? '' ), 'bisheng.json declares plugin.slug = wpdocs' );
$assert( count( $manifest['slots'] ?? array() ) === 15, 'bisheng.json declares all 15 server + js_dict slots' );
$assert( 'region' === ( $manifest['slots']['comments_intro_region']['type'] ?? '' ), 'comments_intro_region uses region slot type' );
$assert( array( 'date' ) === ( $manifest['slots']['sync_attribution_dated']['tokens'] ?? array() ), 'sync_attribution_dated declares {date} token' );
$assert( array( 'page' ) === ( $manifest['slots']['js.block_instructions_bound']['tokens'] ?? array() ), 'js.block_instructions_bound declares {page} token' );
$assert( 'cocobook-docs/comments' === ( $manifest['surfaces']['blocks'][0]['blockName'] ?? '' ), 'bisheng.json declares cocobook-docs/comments block surface' );
$assert( '/document/*' === ( $manifest['surfaces']['routes'][0]['pattern'] ?? '' ), 'bisheng.json declares /document/* route surface' );
foreach ( $manifest['slots'] as $skey => $sdef ) {
	$assert( ! empty( $sdef['ai']['intent'] ) && ! empty( $sdef['ai']['autoApplyPolicy'] ), "slot {$skey} defines AI-native guardrails" );
}
$wp_meta = json_decode( (string) file_get_contents( $wpdocs_root . '/wenpai-plugin.json' ), true );
$assert( in_array( 'bisheng.json', $wp_meta['include_paths'] ?? array(), true ), 'wenpai-plugin.json packages bisheng.json' );

$banned_placeholder_word = "\u{5360}\u{4f4d}";
$checked_files           = array(
	$wpdocs_root . '/bisheng.json',
	$wpdocs_root . '/src/BishengSlots.php',
	$wpdocs_root . '/src/Frontend.php',
	$wpdocs_root . '/src/Embed.php',
	$wpdocs_root . '/assets/comments-block.js',
	$wpdocs_root . '/assets/comments-front.css',
);
foreach ( $checked_files as $cf ) {
	$body = (string) file_get_contents( $cf );
	$base = basename( $cf );
	$assert( false === strpos( $body, $banned_placeholder_word ), "{$base} contains zero banned UI word" );
	$assert( 0 === preg_match( '/\bBisheng_[A-Za-z0-9_]+\b/', $body ), "{$base} contains zero Bisheng_* hard class references" );
}

$ref_source = new ReflectionMethod( \Wpdocs\Frontend::class, 'source_note' );
$ref_source->setAccessible( true );

// 2. Bisheng deactivated (zero filters registered): 0 errors, local {date} interpolation, 0 data-bs-bind.
$dated_off = (string) $ref_source->invoke( null, array( 'id' => 108 ), array( 'updated_at' => '2026-12-30 08:00:00' ) );
$plain_off = (string) $ref_source->invoke( null, array( 'id' => 108 ), array() );
$assert( false !== strpos( $dated_off, '2026-12-30' ) && false === strpos( $dated_off, '{date}' ), 'Bisheng off: sync_attribution_dated interpolates {date} locally' );
$assert( false === strpos( $dated_off, 'data-bs-bind' ) && false === strpos( $plain_off, 'data-bs-bind' ), 'Bisheng off: source_note emits 0 data-bs-bind' );

\Wpdocs\Frontend::reset_comments_mount();
$mount_off = \Wpdocs\Embed::shortcode( array( 'page' => '108' ) );
$assert( false !== strpos( $mount_off, 'data-bs-preserve="1"' ) && false !== strpos( $mount_off, 'data-product-comments' ), 'Bisheng off: dynamic comments stream keeps data-bs-preserve="1"' );
$assert( false === strpos( $mount_off, 'data-bs-bind' ), 'Bisheng off: comments mount emits 0 data-bs-bind' );

$unbound_editor              = \Wpdocs\Embed::render( '' );
$GLOBALS['bs_test_can_edit'] = false;
$unbound_anon                = \Wpdocs\Embed::render( '' );
$GLOBALS['bs_test_can_edit'] = true;
$assert( false !== strpos( $unbound_editor, 'wpdocs-notice' ) && false === strpos( $unbound_editor, 'data-bs-bind' ), 'Bisheng off: editor unbound notice renders cleanly with 0 data-bs-bind' );
$assert( '' === $unbound_anon, 'Anonymous visitor receives empty output for unbound comments shortcode' );

$giw_html = '<a href="https://feicode.com/org/docs/src/main/a.md" class="giw-edit_link" target="_blank" rel="noreferrer noopener">Edit this page</a>';
$assert( $giw_html === \Wpdocs\Embed::filter_giw_edit_link( $giw_html, 'giw_edit_link', array() ), 'Bisheng off: [giw_edit_link] passes through unchanged' );

// 3. Anonymous visitor with active Bisheng overrides: overrides apply, still 0 data-bs-bind.
$overrides = array(
	'sync_attribution_dated'      => '同步自青册知识库（修订：{date}）',
	'sync_attribution_plain'      => '同步自青册知识库',
	'git_edit_link_label'         => '在代码仓提交修订',
	'comments_heading'            => '章节交流区',
	'join_discussion_btn'         => '发表见解',
	'comments_intro_region'       => '<p class="wpdocs-comments-lead">欢迎提交<strong>文档勘误</strong>与实战补充。</p>',
	'comments_empty_state'        => '当前还没有读者留言，欢迎抢先发言。',
	'comments_unbound_notice'     => '请先在区块侧栏填写青册页面编号。',
	'js.block_title'              => '青册章节讨论',
	'js.block_instructions_bound' => '当前关联页面：{page}',
	'js.comments_offline_hint'    => '讨论服务连接中，请稍后再试。',
);
$edit_mode = false;

add_filter(
	'bisheng_slot_text',
	static function ( $default, string $slug, string $key, array $args = array() ) use ( &$overrides, &$edit_mode ): string {
		$tpl = ( 'wpdocs' === $slug && isset( $overrides[ $key ] ) ) ? $overrides[ $key ] : (string) $default;
		if ( $edit_mode ) {
			return $tpl;
		}
		foreach ( (array) ( $args['tokens'] ?? array() ) as $tk => $tv ) {
			$tpl = str_replace( '{' . $tk . '}', (string) $tv, $tpl );
		}
		return $tpl;
	},
	10,
	4
);
add_filter(
	'bisheng_slot_region',
	static function ( $default_html, string $slug, string $key ) use ( &$overrides ): string {
		return ( 'wpdocs' === $slug && isset( $overrides[ $key ] ) ) ? $overrides[ $key ] : (string) $default_html;
	},
	10,
	3
);
add_filter(
	'bisheng_slot_attrs',
	static function ( string $attrs, string $slug, string $key, array $args = array() ) use ( &$edit_mode ): string {
		if ( ! $edit_mode ) {
			return $attrs;
		}
		$extra = ' data-bs-bind="slot:' . $slug . ':' . $key . '"';
		if ( isset( $args['default'] ) && '' !== (string) $args['default'] ) {
			$extra .= ' data-bs-default="' . esc_attr( (string) $args['default'] ) . '"';
		}
		return $attrs . $extra;
	},
	10,
	4
);
add_filter(
	'bisheng_region_attrs',
	static function ( string $attrs, string $slug, string $key ) use ( &$edit_mode ): string {
		return $edit_mode ? $attrs . ' data-bs-bind="region:' . $slug . ':' . $key . '"' : $attrs;
	},
	10,
	3
);
add_filter(
	'bisheng_get_plugin_overrides',
	static function ( array $defaults, string $slug ) use ( &$overrides ): array {
		return 'wpdocs' === $slug ? array_merge( $defaults, $overrides ) : $defaults;
	},
	10,
	2
);

$dated_anon = (string) $ref_source->invoke( null, array( 'id' => 108 ), array( 'updated_at' => '2026-12-30 08:00:00' ) );
$plain_anon = (string) $ref_source->invoke( null, array( 'id' => 108 ), array() );
\Wpdocs\Frontend::reset_comments_mount();
$mount_anon = \Wpdocs\Embed::shortcode( array( 'page' => '108' ) );
$giw_anon   = \Wpdocs\Embed::filter_giw_edit_link( $giw_html, 'giw_edit_link', array() );
\Wpdocs\Embed::register_block();

$assert( false !== strpos( $dated_anon, '同步自青册知识库（修订：2026-12-30）' ) && false === strpos( $dated_anon, 'data-bs-bind' ), 'Anonymous mode: dated attribution override applies with 0 data-bs-bind' );
$assert( false !== strpos( $plain_anon, '同步自青册知识库' ) && false === strpos( $plain_anon, 'data-bs-bind' ), 'Anonymous mode: plain attribution override applies with 0 data-bs-bind' );
$assert( false !== strpos( $mount_anon, '章节交流区' ) && false !== strpos( $mount_anon, '发表见解' ) && false !== strpos( $mount_anon, '<strong>文档勘误</strong>' ) && false !== strpos( $mount_anon, '当前还没有读者留言，欢迎抢先发言。' ), 'Anonymous mode: heading, CTA, intro region, and empty-state overrides render' );
$assert( false === strpos( $mount_anon, 'data-bs-bind' ) && false === strpos( $mount_anon, 'data-bs-default' ), 'Anonymous mode: comments mount emits strictly 0 data-bs-bind / data-bs-default' );
$assert( false !== strpos( $giw_anon, '>在代码仓提交修订</a>' ) && false === strpos( $giw_anon, 'data-bs-bind' ), 'Anonymous mode: [giw_edit_link] override applies with 0 data-bs-bind' );
$assert( $giw_html === \Wpdocs\Embed::filter_giw_edit_link( $giw_html, 'giw_edit_link', array( 'text' => 'Explicit text' ) ), 'Explicit [giw_edit_link text="..."] parameter takes precedence over global slot' );
$assert( '青册章节讨论' === ( $GLOBALS['bs_test_localized']['wpdocs-comments-block']['WpdocsCommentsCopy']['js.block_title'] ?? '' ), 'Block editor script receives js_dict overrides via WpdocsCommentsCopy' );
$assert( '讨论服务连接中，请稍后再试。' === ( $GLOBALS['bs_test_localized']['wpdocs-comments-widget']['WpdocsCommentsI18n']['js.comments_offline_hint'] ?? '' ), 'Front-end widget receives js_dict overrides via WpdocsCommentsI18n' );

// 4. Authorized Bisheng front-end edit mode (`?bisheng_edit=1`): emits exact data-bs-bind attributes.
$edit_mode  = true;
$dated_edit = (string) $ref_source->invoke( null, array( 'id' => 108 ), array( 'updated_at' => '2026-12-30 08:00:00' ) );
$plain_edit = (string) $ref_source->invoke( null, array( 'id' => 108 ), array() );
\Wpdocs\Frontend::reset_comments_mount();
$mount_edit   = \Wpdocs\Embed::shortcode( array( 'page' => '108' ) );
$unbound_edit = \Wpdocs\Embed::render( '' );
$giw_edit     = \Wpdocs\Embed::filter_giw_edit_link( $giw_html, 'giw_edit_link', array() );

$assert( false !== strpos( $dated_edit, 'data-bs-bind="slot:wpdocs:sync_attribution_dated"' ) && false !== strpos( $dated_edit, '{date}' ), 'Edit mode: dated attribution binds slot and preserves un-flattened {date} token' );
$assert( false !== strpos( $plain_edit, 'data-bs-bind="slot:wpdocs:sync_attribution_plain"' ), 'Edit mode: plain attribution binds slot' );
$assert( false !== strpos( $mount_edit, 'data-bs-bind="slot:wpdocs:comments_heading"' ), 'Edit mode: comments heading binds slot' );
$assert( false !== strpos( $mount_edit, 'data-bs-bind="slot:wpdocs:join_discussion_btn"' ), 'Edit mode: join_discussion_btn binds slot' );
$assert( false !== strpos( $mount_edit, 'data-bs-bind="region:wpdocs:comments_intro_region"' ), 'Edit mode: comments_intro_region binds region' );
$assert( false !== strpos( $mount_edit, 'data-bs-bind="slot:wpdocs:comments_empty_state"' ), 'Edit mode: comments_empty_state binds slot' );
$assert( false !== strpos( $mount_edit, 'id="wpdocs-comments-stream" class="wpdocs-comments-stream" data-bs-preserve="1" data-product-comments' ), 'Edit mode: dynamic comments stream keeps data-bs-preserve="1"' );
$assert( false !== strpos( $unbound_edit, 'data-bs-bind="slot:wpdocs:comments_unbound_notice"' ), 'Edit mode: editor unbound notice binds slot' );
$assert( false !== strpos( $giw_edit, 'data-bs-bind="slot:wpdocs:git_edit_link_label"' ), 'Edit mode: [giw_edit_link] binds git_edit_link_label slot' );

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED {$failed}\n" );
	exit( 1 );
}
echo "ALL PASS ({$passed} assertions)\n";
exit( 0 );
