<?php
/**
 * Offline unit tests for G-WPMU-10:
 *  1. Single-site (`! is_multisite()`) disk cache zero regression (`cache/wpdocs/`).
 *  2. Multisite (`is_multisite()`) `blog_id=2` & `blog_id=3` read/write/stale/clear isolation.
 *  3. `wpdocs/status` dual-channel registration (WP 6.9+ Core Abilities + `wpbee_connect_external_tools`),
 *     `manage_options` permission refusal, read-only zero disk side effects, and zero token leakage.
 *
 * Run:
 *   php tests/unit-wpdocs-multisite-cache.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

require_once __DIR__ . '/MultisiteCacheTestHelper.php';

use Wpdocs\Abilities;
use Wpdocs\Cache;
use Wpdocs\Catalog;
use Wpdocs\Client;
use Wpdocs\Core;

// =========================================================================
// 1. Single-site (`! is_multisite()`) zero regression
// =========================================================================
$GLOBALS['wpdocs_ut_multisite'] = false;
$GLOBALS['wpdocs_ut_blog_id']   = 1;

$expected_single_dir = $wpdocs_content . '/cache/wpdocs/';
wpdocs_ms_expect( 'single-site is_multisite false', Cache::is_multisite(), false );
wpdocs_ms_expect( 'single-site scope_key', Cache::scope_key(), 'single' );
wpdocs_ms_expect( 'single-site relative_dir', Cache::relative_dir(), 'cache/wpdocs/' );
wpdocs_ms_expect( 'single-site Cache::dir matches legacy path', Cache::dir( null, false ), $expected_single_dir );
wpdocs_ms_expect( 'single-site peek on missing dir creates nothing', Client::peek( 'page_42' ), null );
wpdocs_ms_expect( 'single-site cache dir not created on read', is_dir( $expected_single_dir ), false );

$single_doc = Client::remember(
	'page_42',
	300,
	static function (): array {
		return array(
			'id'    => 42,
			'title' => 'Single Site Doc',
		);
	}
);
wpdocs_ms_expect( 'single-site remember returns payload', $single_doc['title'] ?? '', 'Single Site Doc' );
wpdocs_ms_expect( 'single-site cache_dir exact path', Client::cache_dir(), $expected_single_dir );
wpdocs_ms_expect( 'single-site silence index.php created', is_file( $expected_single_dir . 'index.php' ), true );
wpdocs_ms_expect( 'single-site no site-1 subdir created', is_dir( $expected_single_dir . 'site-1' ), false );
wpdocs_ms_expect( 'single-site peek hits disk cache', Client::peek( 'page_42' )['d']['title'] ?? '', 'Single Site Doc' );

$removed_single = Client::clear_cache();
wpdocs_ms_expect( 'single-site clear_cache removes 1 json entry', $removed_single, 1 );
wpdocs_ms_expect( 'single-site cache dir removed after clear', is_dir( $expected_single_dir ), false );

// =========================================================================
// 2. Multisite (`is_multisite()`) blog_id=2 and blog_id=3 full isolation
// =========================================================================
$GLOBALS['wpdocs_ut_multisite'] = true;

// --- Site 2 writes ---
switch_to_blog( 2 );
$site2_dir = $wpdocs_content . '/cache/wpdocs/site-2/';
$site3_dir = $wpdocs_content . '/cache/wpdocs/site-3/';

wpdocs_ms_expect( 'multisite blog 2 scope_key', Cache::scope_key(), 'site-2' );
wpdocs_ms_expect( 'multisite blog 2 relative_dir', Cache::relative_dir(), 'cache/wpdocs/site-2/' );
wpdocs_ms_expect( 'multisite blog 2 cache_dir path', Client::cache_dir(), $site2_dir );
wpdocs_ms_expect( 'multisite root silence index exists', is_file( $wpdocs_content . '/cache/wpdocs/index.php' ), true );
wpdocs_ms_expect( 'multisite blog 2 silence index exists', is_file( $site2_dir . 'index.php' ), true );

Client::remember(
	'page_100',
	300,
	static function (): array {
		return array(
			'id'    => 100,
			'title' => 'Brand Alpha Page 100',
		);
	}
);
Client::remember(
	'catalog_v1',
	300,
	static function (): array {
		return array(
			'built'    => '2026-12-07T10:00:00+00:00',
			'books'    => array( 1 => array( 'id' => 1 ), 2 => array( 'id' => 2 ) ),
			'pages'    => array( 10 => array( 'id' => 10 ), 11 => array( 'id' => 11 ) ),
			'by_wp_id' => array( '5' => 10 ),
		);
	}
);
$cat_blog2 = Catalog::get();
wpdocs_ms_expect( 'blog 2 catalog memoized pages count', count( $cat_blog2['pages'] ?? array() ), 2 );

// --- Site 3 writes with identical cache keys ---
switch_to_blog( 3 );
wpdocs_ms_expect( 'blog 3 does not see blog 2 page_100', Client::peek( 'page_100' ), null );
wpdocs_ms_expect( 'blog 3 cache_dir path', Client::cache_dir(), $site3_dir );

Client::remember(
	'page_100',
	300,
	static function (): array {
		return array(
			'id'    => 100,
			'title' => 'Brand Beta Page 100',
		);
	}
);
Client::remember(
	'page_200',
	300,
	static function (): array {
		return array(
			'id'    => 200,
			'title' => 'Brand Beta Page 200',
		);
	}
);
Client::remember(
	'catalog_v1',
	300,
	static function (): array {
		return array(
			'built'    => '2026-12-07T11:30:00+00:00',
			'books'    => array( 9 => array( 'id' => 9 ) ),
			'pages'    => array(
				100 => array( 'id' => 100 ),
				200 => array( 'id' => 200 ),
				300 => array( 'id' => 300 ),
				400 => array( 'id' => 400 ),
			),
			'by_wp_id' => array( '21' => 100, '22' => 200, '23' => 300 ),
		);
	}
);
$cat_blog3 = Catalog::get();
wpdocs_ms_expect( 'blog 3 catalog isolated from blog 2 memo', count( $cat_blog3['pages'] ?? array() ), 4 );

// --- Verify blog 2 was NOT overwritten by blog 3, then mark stale & clear blog 2 ---
switch_to_blog( 2 );
wpdocs_ms_expect( 'blog 2 page_100 intact after blog 3 write', Client::peek( 'page_100' )['d']['title'] ?? '', 'Brand Alpha Page 100' );
wpdocs_ms_expect( 'blog 2 catalog memo intact', count( Catalog::get()['pages'] ?? array() ), 2 );

$flushed_b2 = Core::flush_pages();
wpdocs_ms_expect( 'blog 2 flush_pages marks 1 page stale', $flushed_b2, 1 );
wpdocs_ms_expect( 'blog 2 page_100 marked stale', Client::peek( 'page_100' )['s'] ?? false, true );

switch_to_blog( 3 );
wpdocs_ms_expect( 'blog 3 page_100 still fresh after blog 2 flush', Client::peek( 'page_100' )['s'] ?? true, false );

switch_to_blog( 2 );
$cleared_b2 = Client::clear_cache();
wpdocs_ms_expect( 'blog 2 clear_cache removes 2 json files', $cleared_b2, 2 );
wpdocs_ms_expect( 'blog 2 directory deleted', is_dir( $site2_dir ), false );
wpdocs_ms_expect( 'blog 3 directory untouched by blog 2 clear', is_dir( $site3_dir ), true );

switch_to_blog( 3 );
wpdocs_ms_expect( 'blog 3 page_100 still readable after blog 2 clear', Client::peek( 'page_100' )['d']['title'] ?? '', 'Brand Beta Page 100' );
wpdocs_ms_expect( 'blog 3 page_200 still readable after blog 2 clear', Client::peek( 'page_200' )['d']['title'] ?? '', 'Brand Beta Page 200' );
wpdocs_ms_expect( 'blog 3 catalog still cached after blog 2 clear', count( Catalog::get()['pages'] ?? array() ), 4 );

// =========================================================================
// 3. `wpdocs/status` Ability registration, permission gate & zero token leak
// =========================================================================
$plugin_header = (string) file_get_contents( __DIR__ . '/../wpdocs.php' );
wpdocs_ms_expect(
	'wpdocs.php does not declare Requires Plugins: mcp-adapter',
	false === stripos( $plugin_header, 'mcp-adapter' ),
	true
);

Abilities::reset();
$GLOBALS['wpdocs_ut_actions'] = array();
Abilities::register();
Abilities::register(); // Idempotent second call.
wpdocs_ms_expect(
	'wp_abilities_api_init registers at priority 20 (after wpbee-connect)',
	$GLOBALS['wpdocs_ut_actions']['wp_abilities_api_init'][0]['priority'] ?? 0,
	20
);
Abilities::register_category();
Abilities::register_abilities();

wpdocs_ms_expect( 'Core Ability category wpdocs registered', isset( $GLOBALS['wpdocs_ut_categories']['wpdocs'] ), true );
wpdocs_ms_expect( 'Core Ability wpdocs/status registered', isset( $GLOBALS['wpdocs_ut_abilities']['wpdocs/status'] ), true );

$core_ability = $GLOBALS['wpdocs_ut_abilities']['wpdocs/status'];
wpdocs_ms_expect( 'Core Ability category matches wpdocs', $core_ability['category'], 'wpdocs' );
wpdocs_ms_expect( 'Core Ability readonly annotation', $core_ability['meta']['annotations']['readonly'] ?? false, true );
wpdocs_ms_expect( 'Core Ability destructive annotation false', $core_ability['meta']['annotations']['destructive'] ?? true, false );
wpdocs_ms_expect( 'Core Ability show_in_rest true', $core_ability['meta']['show_in_rest'] ?? false, true );
wpdocs_ms_expect( 'Core Ability input_schema strict object', $core_ability['input_schema']['additionalProperties'] ?? true, false );

$wpbee_tools = apply_filters( 'wpbee_connect_external_tools', array() );
wpdocs_ms_expect( 'wpbee_connect_external_tools exposes wpdocs/status', isset( $wpbee_tools['wpdocs/status'] ), true );
wpdocs_ms_expect( 'wpbee tool category matches namespace', $wpbee_tools['wpdocs/status']['category'] ?? '', 'wpdocs' );

$bridged_ns = apply_filters( 'wpbee_connect_abilities_bridge_namespaces', array( 'wpmind', 'wpsss' ) );
wpdocs_ms_expect( 'wpbee bridge namespaces includes wpdocs', in_array( 'wpdocs', $bridged_ns, true ), true );

$null_valid = apply_filters( 'wp_ability_validate_input', new WP_Error( 'invalid', 'null' ), null, 'wpdocs/status' );
wpdocs_ms_expect( 'wp_ability_validate_input accepts null for wpdocs/status', $null_valid, true );

// --- Permission refusal when user lacks `manage_options` ---
$GLOBALS['wpdocs_ut_can_manage'] = false;
wpdocs_ms_expect( 'permission denied when not manage_options', Abilities::permission_manage_options(), false );
$denied = Abilities::execute_status();
wpdocs_ms_expect( 'execute_status returns WP_Error when unauthorized', is_wp_error( $denied ), true );
wpdocs_ms_expect( 'unauthorized error code', $denied instanceof WP_Error ? $denied->get_error_code() : '', 'wpdocs_forbidden' );
wpdocs_ms_expect( 'unauthorized HTTP status 403', $denied instanceof WP_Error ? ( $denied->get_error_data()['status'] ?? 0 ) : 0, 403 );

// --- Authorized status with ALL secret fields populated -> zero leak assertion ---
$GLOBALS['wpdocs_ut_can_manage'] = true;
switch_to_blog( 3 );

$secrets = array(
	'SECRET_COCO_ID_9911',
	'SECRET_COCO_TOKEN_8822',
	'SECRET_WEBHOOK_REFRESH_7733',
	'SECRET_FORGEJO_PAT_6644',
	'SECRET_GIT_HOOK_5555',
	'SECRET_URL_PASS_4466',
	'SECRET_QUERY_3377',
	'SECRET_HASH_2288',
	'SECRET_GIT_PASS_1199',
	'SECRET_GIT_QUERY_0011',
	'SECRET_ERR_LEAK_9999',
	'leakuser',
	'gituser',
);

update_option(
	'wpdocs_settings',
	array(
		'content_mode'       => 'cocobook',
		'mode'               => 'all',
		'base_url'           => 'https://leakuser:SECRET_URL_PASS_4466@docs.cocobook.com/?api_key=SECRET_QUERY_3377#SECRET_HASH_2288',
		'token_id'           => 'SECRET_COCO_ID_9911',
		'token_secret'       => 'SECRET_COCO_TOKEN_8822',
		'refresh_secret'     => 'SECRET_WEBHOOK_REFRESH_7733',
		'books'              => array( 9, 12 ),
		'git_forgejo_url'    => 'https://gituser:SECRET_GIT_PASS_1199@feicode.com/?token=SECRET_GIT_QUERY_0011',
		'git_forgejo_token'  => 'SECRET_FORGEJO_PAT_6644',
		'git_webhook_secret' => 'SECRET_GIT_HOOK_5555',
		'git_repositories'   => array(
			1 => array(
				'username'     => 'WenPai-org',
				'repository'   => 'wpdocs-handbook',
				'branch'       => 'main',
				'post_type'    => 'post',
				'last_publish' => 1796640000,
			),
		),
	)
);
update_option(
	'wpdocs_health',
	array(
		'ok_at' => 1796639000,
		'down'  => true,
		'err'   => 'HTTP 401 with Authorization Token SECRET_ERR_LEAK_9999',
		'fails' => 2,
	)
);
$GLOBALS['wpdocs_ut_bindings'][3] = array(
	array( 'status' => 'active' ),
	array( 'status' => 'active' ),
	array( 'status' => 'disabled' ),
);

$status = ( $wpbee_tools['wpdocs/status']['execute_callback'] )( array() );
wpdocs_ms_expect( 'authorized execute_status returns array', is_array( $status ), true );
wpdocs_ms_expect( 'status is_multisite true', $status['is_multisite'] ?? false, true );
wpdocs_ms_expect( 'status blog_id 3', $status['blog_id'] ?? 0, 3 );
wpdocs_ms_expect( 'status multisite_cache_isolated true', $status['multisite_cache_isolated'] ?? false, true );
wpdocs_ms_expect( 'status configured_sources_count 2', $status['configured_sources_count'] ?? 0, 2 );
wpdocs_ms_expect( 'status configured_source_types', $status['configured_source_types'] ?? array(), array( 'cocobook', 'git' ) );
wpdocs_ms_expect( 'status cocobook redacted base_url', $status['sources']['cocobook']['base_url'] ?? '', 'https://docs.cocobook.com' );
wpdocs_ms_expect( 'status cocobook token_configured boolean', $status['sources']['cocobook']['token_configured'] ?? false, true );
wpdocs_ms_expect( 'status git redacted forgejo_url', $status['sources']['git']['forgejo_url'] ?? '', 'https://feicode.com' );
wpdocs_ms_expect( 'status git repository_count 1', $status['sources']['git']['repository_count'] ?? 0, 1 );
wpdocs_ms_expect( 'status cache relative_dir isolated', $status['cache']['relative_dir'] ?? '', 'cache/wpdocs/site-3/' );
wpdocs_ms_expect( 'status cache exists true', $status['cache']['exists'] ?? false, true );
wpdocs_ms_expect( 'status cache entry_count 3', $status['cache']['entry_count'] ?? 0, 3 );
wpdocs_ms_expect( 'status cache page_cache_count 2', $status['cache']['page_cache_count'] ?? 0, 2 );
wpdocs_ms_expect( 'status cache catalog_cached true', $status['cache']['catalog_cached'] ?? false, true );
wpdocs_ms_expect( 'status synced_docs_count 4', $status['synced_docs_count'] ?? 0, 4 );
wpdocs_ms_expect( 'status sync bindings_active 2', $status['sync']['bindings_active'] ?? 0, 2 );
wpdocs_ms_expect( 'status sync bindings_total 3', $status['sync']['bindings_total'] ?? 0, 3 );

$serialized = (string) json_encode( $status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
foreach ( $secrets as $secret_needle ) {
	wpdocs_ms_expect(
		"zero token leak for {$secret_needle}",
		false === strpos( $serialized, $secret_needle ),
		true
	);
}
foreach ( array( 'token_id', 'token_secret', 'refresh_secret', 'git_forgejo_token', 'git_webhook_secret', 'forgejo_access_token' ) as $banned_key ) {
	wpdocs_ms_expect(
		"banned credential key {$banned_key} absent",
		false === strpos( $serialized, '"' . $banned_key . '"' ),
		true
	);
}

// --- Read-only zero disk side effect on uncached blog_id = 4 & subsite deletion hook ---
switch_to_blog( 4 );
$site4_dir = $wpdocs_content . '/cache/wpdocs/site-4/';
$status_b4 = Abilities::execute_status();
wpdocs_ms_expect( 'blog 4 status reports cache exists false', $status_b4['cache']['exists'] ?? true, false );
wpdocs_ms_expect( 'blog 4 status did not create directory on disk', is_dir( $site4_dir ), false );

Core::on_uninitialize_site( (object) array( 'blog_id' => 3 ) );
wpdocs_ms_expect( 'on_uninitialize_site removes deleted subsite cache dir', is_dir( $site3_dir ), false );

// Cleanup temp test workspace.
Cache::clear( 2 );
Cache::clear( 3 );
$GLOBALS['wpdocs_ut_multisite'] = false;
Cache::clear();
@rmdir( $wpdocs_content . '/cache' );
@rmdir( $wpdocs_content );
@rmdir( $wpdocs_tmp_root );

if ( $fails > 0 ) {
	fwrite( STDERR, "FAILED {$fails}\n" );
	exit( 1 );
}
echo "ALL PASS\n";
exit( 0 );
