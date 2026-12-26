<?php
/**
 * Wave-7 declarative S2 unlock gate tests for WPDocs (wp-china-yes + wpmind).
 *
 * Covers the 4 mandatory S2 contracts + WPMind llms.txt/Markdown toggle control + status summary:
 *  1. Locked state (`wenpai_is_wp_china_yes_active` / `wenpai_is_wpmind_active` => false):
 *     declarative `field_html()` renders disabled controls, `data-wenpai-plugin-locked="1"`, and `data-wenpai-unlock-state="locked"`.
 *  2. Server-side anti-bypass: both `Wenpai_Admin_Settings::sanitize()` and `Settings::save()` reject forged POST mutations and preserve old values.
 *  3. Unlocked state (filters => true): controls are enabled, saves succeed, and `status.php` renders `data-wenpai-unlock-state="unlocked"` + `已联动`.
 *  4. White-label (`wenpai_plugin_display` whitelabel => true): strips `wpcy.com` and `wenpai.org` links from unlock gate output.
 *  5. `wpmind_ai_docs_enabled => false` disables `WPMind::filter_llms_txt_sections()` and `WPMind::filter_raw_markdown_for_post()`.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}
if ( ! defined( 'WPDOCS_DIR' ) ) {
	define( 'WPDOCS_DIR', $root . '/' );
}
if ( ! defined( 'WPDOCS_VERSION' ) ) {
	define( 'WPDOCS_VERSION', '1.0.0' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['wpdocs_w7_filters'] = array();
$GLOBALS['wpdocs_w7_options'] = array(
	'wpdocs_settings' => array(
		'content_mode'           => 'cocobook',
		'suite_whitelabel_sync'  => false,
		'wpmind_ai_docs_enabled' => false,
	),
);

function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['wpdocs_w7_filters'][ $tag ][ $prio ][] = array( $cb, $args );
	return true;
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) { return add_filter( $tag, $cb, $prio, $args ); }
function remove_action( $tag, $cb, $prio = 10 ) { unset( $tag, $cb, $prio ); return true; }
function remove_all_filters( $tag ) { unset( $GLOBALS['wpdocs_w7_filters'][ $tag ] ); return true; }
function has_filter( $tag, $cb = false ) {
	if ( empty( $GLOBALS['wpdocs_w7_filters'][ $tag ] ) ) { return false; }
	if ( false === $cb ) { return true; }
	foreach ( $GLOBALS['wpdocs_w7_filters'][ $tag ] as $p => $list ) {
		foreach ( $list as $item ) {
			if ( $item[0] === $cb ) { return $p; }
		}
	}
	return false;
}
function apply_filters( $tag, $value, ...$extra ) {
	if ( empty( $GLOBALS['wpdocs_w7_filters'][ $tag ] ) ) { return $value; }
	ksort( $GLOBALS['wpdocs_w7_filters'][ $tag ] );
	foreach ( $GLOBALS['wpdocs_w7_filters'][ $tag ] as $list ) {
		foreach ( $list as $item ) {
			$call  = array_slice( array_merge( array( $value ), $extra ), 0, max( 1, (int) $item[1] ) );
			$value = call_user_func_array( $item[0], $call );
		}
	}
	return $value;
}
function __( $t, $d = '' ) { unset( $d ); return (string) $t; }
function esc_html__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $t, $d = '' ) { unset( $d ); return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $u ) { return (string) $u; }
function esc_html_e( $t, $d = '' ) { echo esc_html__( $t, $d ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr__( $t, $d ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_kses( $h, $a ) { unset( $a ); return (string) $h; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_generate_password( $len = 12, $s = true, $es = false ) { unset( $s, $es ); return str_repeat( 'a', (int) $len ); }
function is_multisite() { return false; }
function is_network_admin() { return false; }
function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . ltrim( (string) $p, '/' ); }
function add_query_arg( $a, $u = '' ) {
	return $u . ( false === strpos( (string) $u, '?' ) ? '?' : '&' ) . http_build_query( (array) $a );
}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['wpdocs_w7_options'] ) ? $GLOBALS['wpdocs_w7_options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['wpdocs_w7_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['wpdocs_w7_options'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { unset( $k ); return $d; }
function get_transient( $k ) { unset( $k ); return false; }
function set_transient( $k, $v, $t = 0 ) { unset( $k, $v, $t ); return true; }
function checked( $a, $b = true, $echo = true ) {
	$r = (bool) $a === (bool) $b ? ' checked="checked"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function selected( $a, $b = true, $echo = true ) {
	$r = (string) $a === (string) $b ? ' selected="selected"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function disabled( $a, $b = true, $echo = true ) {
	$r = (bool) $a === (bool) $b ? ' disabled="disabled"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}

require_once $root . '/lib/wenpai-admin-ui/php/load.php';
wenpai_admin_ui_boot();
wenpai_admin_ui_complete();

require_once $root . '/src/Compat/Legacy.php';
require_once $root . '/src/Settings.php';
require_once $root . '/src/Integration/Suite.php';
require_once $root . '/src/Admin/Schema.php';
require_once $root . '/src/Integration/WPMind.php';

$failures = 0;
$assert   = static function ( bool $cond, string $msg ) use ( &$failures ): void {
	echo ( $cond ? '[PASS] ' : '[FAIL] ' ) . $msg . "\n";
	if ( ! $cond ) {
		++$failures;
	}
};

$fw = \Wpdocs\Admin\Schema::framework();
$assert( null !== $fw, 'Schema::framework() initializes Wenpai_Admin_Settings' );

// 1. Locked state (both wp-china-yes & wpmind inactive).
add_filter( 'wenpai_is_wp_china_yes_active', static fn(): bool => false );
add_filter( 'wenpai_is_wpmind_active', static fn(): bool => false );

$wpcy_html = $fw->field_html( 'suite_whitelabel_sync' );
$mind_html = $fw->field_html( 'wpmind_ai_docs_enabled' );

$assert(
	false !== strpos( $wpcy_html, 'data-wenpai-requires-plugin="wp-china-yes"' )
	&& false !== strpos( $wpcy_html, 'data-wenpai-plugin-locked="1"' )
	&& false !== strpos( $wpcy_html, 'data-wenpai-unlock-state="locked"' )
	&& false !== strpos( $wpcy_html, 'disabled' ),
	'suite_whitelabel_sync renders locked native S2 gate & disabled input when WPCY inactive'
);
$assert(
	false !== strpos( $mind_html, 'data-wenpai-requires-plugin="wpmind"' )
	&& false !== strpos( $mind_html, 'data-wenpai-plugin-locked="1"' )
	&& false !== strpos( $mind_html, 'data-wenpai-unlock-state="locked"' )
	&& false !== strpos( $mind_html, 'disabled' ),
	'wpmind_ai_docs_enabled renders locked native S2 gate & disabled input when WPMind inactive'
);

// 2. Server-side anti-bypass: Wenpai_Admin_Settings::sanitize() + Settings::save() preserve old values.
$san_locked = $fw->sanitize(
	array(
		'suite_whitelabel_sync'  => '1',
		'wpmind_ai_docs_enabled' => '1',
	)
);
$assert(
	empty( $san_locked['suite_whitelabel_sync'] ) && empty( $san_locked['wpmind_ai_docs_enabled'] ),
	'Wenpai_Admin_Settings::sanitize() rejects forged mutations for locked S2 fields and preserves old values'
);

$saved_locked = \Wpdocs\Settings::save(
	array(
		'content_mode'           => 'cocobook',
		'suite_whitelabel_sync'  => '1',
		'wpmind_ai_docs_enabled' => '1',
	)
);
$assert(
	false === (bool) $saved_locked['suite_whitelabel_sync']
	&& false === (bool) $saved_locked['wpmind_ai_docs_enabled'],
	'Settings::save() rejects forged POST for locked S2 fields and preserves stored false values'
);

// 3. White-label hides wpcy.com and wenpai.org links in locked unlock gates.
add_filter(
	'wenpai_plugin_display',
	static fn( array $m ): array => array_merge( $m, array( 'whitelabel' => true, 'hide_links' => true ) )
);
$wpcy_wl = $fw->field_html( 'suite_whitelabel_sync' );
$mind_wl = $fw->field_html( 'wpmind_ai_docs_enabled' );
$assert(
	false === strpos( $wpcy_wl, 'wpcy.com' ) && false === strpos( $wpcy_wl, 'wenpai.org' )
	&& false === strpos( $mind_wl, 'wpcy.com' ) && false === strpos( $mind_wl, 'wenpai.org' ),
	'White-label mode strips wpcy.com and wenpai.org links from declarative S2 unlock gates'
);
remove_all_filters( 'wenpai_plugin_display' );

// 4. Unlocked state (both wp-china-yes & wpmind active).
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
remove_all_filters( 'wenpai_is_wpmind_active' );
add_filter( 'wenpai_is_wp_china_yes_active', static fn(): bool => true );
add_filter( 'wenpai_is_wpmind_active', static fn(): bool => true );

$wpcy_open = $fw->field_html( 'suite_whitelabel_sync' );
$mind_open = $fw->field_html( 'wpmind_ai_docs_enabled' );
$assert(
	false === strpos( $wpcy_open, 'data-wenpai-plugin-locked="1"' )
	&& false === strpos( $mind_open, 'data-wenpai-plugin-locked="1"' ),
	'Declarative fields unlock cleanly when wp-china-yes and wpmind are active'
);

$saved_open = \Wpdocs\Settings::save(
	array(
		'content_mode'           => 'cocobook',
		'suite_whitelabel_sync'  => '1',
		'wpmind_ai_docs_enabled' => '1',
	)
);
$assert(
	true === (bool) $saved_open['suite_whitelabel_sync']
	&& true === (bool) $saved_open['wpmind_ai_docs_enabled'],
	'Settings::save() permits updating both S2 fields when hub plugins are active'
);

// 5. Native unlock_gate renders unlocked + 已联动 when active (matching status.php card).
$gate_wpcy_on = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wp-china-yes', 'active' => true, 'active_status_label' => '已联动' ) );
$gate_mind_on = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wpmind', 'active' => true, 'active_status_label' => '已联动' ) );
$assert(
	false !== strpos( $gate_wpcy_on, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $gate_wpcy_on, '已联动' )
	&& false !== strpos( $gate_mind_on, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $gate_mind_on, '已联动' ),
	'Native unlock_gate switches to unlocked + 已联动 for both wp-china-yes and wpmind'
);

// 6. WPMind integration honors wpmind_ai_docs_enabled switch.
$GLOBALS['wpdocs_w7_options']['wpdocs_settings']['wpmind_ai_docs_enabled'] = false;
$assert( false === \Wpdocs\Integration\WPMind::is_ai_docs_enabled(), 'WPMind::is_ai_docs_enabled() reflects disabled setting' );
$existing = array( 'recent' => 'keep' );
$assert(
	$existing === \Wpdocs\Integration\WPMind::filter_llms_txt_sections( $existing, 'default' ),
	'WPMind::filter_llms_txt_sections() short-circuits when wpmind_ai_docs_enabled is false'
);
$fake_post = (object) array( 'ID' => 42, 'post_content' => '<p>Doc</p>' );
$assert(
	null === \Wpdocs\Integration\WPMind::filter_raw_markdown_for_post( null, $fake_post ),
	'WPMind::filter_raw_markdown_for_post() short-circuits when wpmind_ai_docs_enabled is false'
);
$GLOBALS['wpdocs_w7_options']['wpdocs_settings']['wpmind_ai_docs_enabled'] = true;
$assert( true === \Wpdocs\Integration\WPMind::is_ai_docs_enabled(), 'WPMind::is_ai_docs_enabled() returns true when enabled' );

// 7. status.php contains ecosystem linkage section using native unlock_gate().
$status_src = (string) file_get_contents( $root . '/src/Admin/views/status.php' );
$assert(
	false !== strpos( $status_src, 'wpdocs-ecosystem-linkage' )
	&& false !== strpos( $status_src, 'Wenpai_Admin_UI::ecosystem_card(' ),
	'status.php includes ecosystem linkage section powered by native Wenpai_Admin_UI::ecosystem_card()'
);

if ( $failures > 0 ) {
	fwrite( STDERR, "WPDocs Wave-7 unlock gate test failed: {$failures} assertions.\n" );
	exit( 1 );
}
echo "WPDocs Wave-7 unlock gate test passed (14/14 assertions).\n";
