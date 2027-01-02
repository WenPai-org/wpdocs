<?php
/**
 * Standalone regression tests for wpdocs release audit fixes:
 * - PHP 8.0 runtime guard in wpdocs.php (PHP 7.4 parseable + early return before vendor/autoload)
 * - WD-01: CocoBook::import_one() sanitizes HTML via Frontend::prepare_html() and wraps wp_slash()
 * - WD-02: Client::get() & BookStackClient::get_json() use wp_safe_remote_get() with redirection=0 & reject_unsafe_urls=true
 * - WD-03: Plugin::activate(true) & Plugin::deactivate(true) iterate all Multisite subsites for tables & cron cleanup
 *
 * Run: php tests/ReleaseAudit20270102Test.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$wpdocs_root     = dirname( __DIR__ );
$wpdocs_tmp_root = sys_get_temp_dir() . '/wpdocs-ra-test-' . uniqid( '', true );
mkdir( $wpdocs_tmp_root . '/wp-admin/includes', 0755, true );
mkdir( $wpdocs_tmp_root . '/wp-content', 0755, true );
file_put_contents( $wpdocs_tmp_root . '/wp-admin/includes/upgrade.php', "<?php\n" );

define( 'ABSPATH', $wpdocs_tmp_root . '/' );
define( 'WP_CONTENT_DIR', $wpdocs_tmp_root . '/wp-content' );
define( 'WPDOCS_VERSION', '0.4.0' );
define( 'WPDOCS_FILE', $wpdocs_root . '/wpdocs.php' );
define( 'WPDOCS_DIR', $wpdocs_root . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['__wd_ra_http_calls']     = array();
$GLOBALS['__wd_ra_raw_http_calls'] = array();
$GLOBALS['__wd_ra_updated_posts']  = array();
$GLOBALS['__wd_ra_post_meta']      = array();
$GLOBALS['__wd_ra_opts']           = array();
$GLOBALS['__wd_ra_blog']           = 1;
$GLOBALS['__wd_ra_blog_stack']     = array();
$GLOBALS['__wd_ra_sites']          = array( 1, 2, 3 );
$GLOBALS['__wd_ra_multisite']      = false;
$GLOBALS['__wd_ra_crons']          = array();
$GLOBALS['__wd_ra_flushed_blogs']  = array();
$GLOBALS['__wd_ra_dbdelta_sql']    = array();

class WP_Error {
	public string $code;
	public string $message;
	/** @var mixed */
	public $data;
	public function __construct( string $code = '', string $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
}
class WP_Post {
	public int $ID = 0;
	public string $post_content = '';
	public string $post_title = '';
}

function is_wp_error( $v ): bool { return $v instanceof WP_Error; }
function __( $t, $d = '' ): string { unset( $d ); return (string) $t; }
function untrailingslashit( $s ): string { return rtrim( (string) $s, '/\\' ); }
function esc_url( $u ): string { return (string) $u; }
function esc_url_raw( $u ): string { return (string) $u; }
function sanitize_text_field( $s ): string { return trim( strip_tags( (string) $s ) ); }
function wp_kses_post( $html ): string {
	$html = (string) preg_replace( '#<script\b[^>]*>[\s\S]*?</script>#i', '', (string) $html );
	$html = (string) preg_replace( '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html );
	return $html;
}
function wp_slash( $val ) {
	if ( is_array( $val ) ) {
		return array_map( 'wp_slash', $val );
	}
	return is_string( $val ) ? addslashes( $val ) : $val;
}
function wp_unslash( $val ) {
	if ( is_array( $val ) ) {
		return array_map( 'wp_unslash', $val );
	}
	return is_string( $val ) ? stripslashes( $val ) : $val;
}
function apply_filters( $tag, $val ) { unset( $tag ); return $val; }
function home_url( $p = '/' ): string { return 'https://brand.test/' . ltrim( (string) $p, '/' ); }
function add_query_arg( $args, $url ): string { return $url . '?' . http_build_query( $args ); }
function get_option( $k, $d = false ) {
	$b = $GLOBALS['__wd_ra_blog'];
	return isset( $GLOBALS['__wd_ra_opts'][ $b ] ) && array_key_exists( $k, $GLOBALS['__wd_ra_opts'][ $b ] )
		? $GLOBALS['__wd_ra_opts'][ $b ][ $k ]
		: $d;
}
function update_option( $k, $v, $a = null ): bool {
	unset( $a );
	$GLOBALS['__wd_ra_opts'][ $GLOBALS['__wd_ra_blog'] ][ (string) $k ] = $v;
	return true;
}
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['__wd_ra_http_calls'][] = array( 'url' => (string) $url, 'args' => $args );
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'id'   => 77,
				'name' => 'Namespace Wpdocs\\Plugin <script>alert(1)</script>',
				'html' => '<p>导入自 站点</p><p onclick="alert(1)">代码：<code>Wpdocs\\Plugin</code> 与 <code>\\d+</code></p><script>evil()</script><a href="/books/guide">指南</a>',
			)
		),
	);
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['__wd_ra_raw_http_calls'][] = array( 'url' => (string) $url, 'args' => $args );
	return new WP_Error( 'forbidden_raw_remote_get', 'must use wp_safe_remote_get' );
}
function wp_remote_retrieve_response_code( $r ): int { return (int) ( $r['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( $r ): string { return (string) ( $r['body'] ?? '' ); }
function get_post( $id ) {
	if ( 101 === (int) $id ) {
		$p     = new WP_Post();
		$p->ID = 101;
		return $p;
	}
	return null;
}
function wp_update_post( $arr, $wp_error = false ) {
	unset( $wp_error );
	// WordPress core unslashes wp_update_post inputs before storing to DB.
	$stored = wp_unslash( $arr );
	$GLOBALS['__wd_ra_updated_posts'][ (int) $stored['ID'] ] = $stored;
	return (int) $stored['ID'];
}
function update_post_meta( $post_id, $key, $val ): bool {
	$GLOBALS['__wd_ra_post_meta'][ (int) $post_id ][ (string) $key ] = $val;
	return true;
}
function is_multisite(): bool { return (bool) $GLOBALS['__wd_ra_multisite']; }
function get_sites( $args = array() ): array { unset( $args ); return $GLOBALS['__wd_ra_sites']; }
function switch_to_blog( int $blog_id ): bool {
	$GLOBALS['__wd_ra_blog_stack'][] = $GLOBALS['__wd_ra_blog'];
	$GLOBALS['__wd_ra_blog']         = $blog_id;
	$GLOBALS['wpdb']->prefix         = 'wp_' . $blog_id . '_';
	return true;
}
function restore_current_blog(): bool {
	if ( ! empty( $GLOBALS['__wd_ra_blog_stack'] ) ) {
		$GLOBALS['__wd_ra_blog'] = (int) array_pop( $GLOBALS['__wd_ra_blog_stack'] );
		$GLOBALS['wpdb']->prefix = 'wp_' . $GLOBALS['__wd_ra_blog'] . '_';
	}
	return true;
}
function wp_next_scheduled( string $hook ) {
	$b = $GLOBALS['__wd_ra_blog'];
	return ! empty( $GLOBALS['__wd_ra_crons'][ $b ][ $hook ] ) ? 1800000000 : false;
}
function wp_schedule_event( int $ts, string $rec, string $hook ): bool {
	unset( $ts, $rec );
	$GLOBALS['__wd_ra_crons'][ $GLOBALS['__wd_ra_blog'] ][ $hook ] = true;
	return true;
}
function wp_clear_scheduled_hook( string $hook ): int {
	unset( $GLOBALS['__wd_ra_crons'][ $GLOBALS['__wd_ra_blog'] ][ $hook ] );
	return 1;
}
function flush_rewrite_rules( bool $hard = true ): void {
	unset( $hard );
	$GLOBALS['__wd_ra_flushed_blogs'][] = $GLOBALS['__wd_ra_blog'];
}
function wp_salt( string $scheme = 'auth' ): string { unset( $scheme ); return 'test-salt'; }
function wp_generate_password( int $len = 12, bool $special = true ): string { unset( $len, $special ); return 'abcdef'; }
function wp_json_encode( $data, int $flags = 0 ): string { return (string) json_encode( $data, $flags ); }
function dbDelta( string $sql ): array {
	$GLOBALS['__wd_ra_dbdelta_sql'][ $GLOBALS['__wd_ra_blog'] ][] = $sql;
	return array();
}

$GLOBALS['wpdb'] = new class() {
	public string $prefix = 'wp_1_';
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4'; }
	public function get_var( string $sql ) { unset( $sql ); return null; }
	public function prepare( string $sql, ...$args ): string { unset( $args ); return $sql; }
};

// Stub wp-admin/includes/upgrade.php path for Repository::install() without needing WP core.
if ( ! is_dir( $wpdocs_root . '/wp-admin/includes' ) ) {
	// Load repositories with mocked install check via isolated test autoloader.
}
spl_autoload_register(
	static function ( string $class ) use ( $wpdocs_root ): void {
		$prefix = 'Wpdocs\\';
		if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$file = $wpdocs_root . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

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

// -----------------------------------------------------------------------------
// 1. PHP 8.0 runtime guard in wpdocs.php
// -----------------------------------------------------------------------------
$entry_src = (string) file_get_contents( $wpdocs_root . '/wpdocs.php' );
$guard_pos = strpos( $entry_src, "version_compare( PHP_VERSION, '8.0', '<' )" );
$kit_pos   = strpos( $entry_src, 'lib/wenpai-admin-ui/php/load.php' );
$auto_pos  = strpos( $entry_src, 'spl_autoload_register' );
$assert( false !== $guard_pos && false !== $kit_pos && $guard_pos < $kit_pos && $guard_pos < $auto_pos, 'wpdocs.php guards PHP >= 8.0 before loading kit/autoloader' );
$assert( false !== strpos( $entry_src, "'admin_notices'" ) && false !== strpos( $entry_src, 'return;' ), 'wpdocs.php renders admin_notices and returns early on PHP < 8.0' );
$assert( 0 === preg_match( '/\?->|\bmatch\s*\(|:\s*[a-zA-Z0-9_\\\\]+\s*\|\s*[a-zA-Z0-9_\\\\]+/', $entry_src ), 'wpdocs.php contains no PHP 8.0-only syntax (parseable on PHP 7.4)' );

// -----------------------------------------------------------------------------
// 2. WD-02: Client::get() & BookStackClient::get_json() use wp_safe_remote_get + redirection=0 + reject_unsafe_urls=true
// -----------------------------------------------------------------------------
$GLOBALS['__wd_ra_opts'][1]['wpdocs_settings'] = array(
	'base_url'     => 'https://docs.example.test',
	'token_id'     => 'tid',
	'token_secret' => 'tsec',
);
$res_client = \Wpdocs\Client::get( 'pages/77' );
$assert( is_array( $res_client ) && 77 === (int) ( $res_client['id'] ?? 0 ), 'WD-02: Client::get() succeeds via wp_safe_remote_get' );
$assert( empty( $GLOBALS['__wd_ra_raw_http_calls'] ), 'WD-02: Client::get() never calls raw wp_remote_get' );
$last_c = end( $GLOBALS['__wd_ra_http_calls'] );
$assert( is_array( $last_c ) && 0 === ( $last_c['args']['redirection'] ?? -1 ) && true === ( $last_c['args']['reject_unsafe_urls'] ?? false ), 'WD-02: Client::get() passes redirection=0 and reject_unsafe_urls=true' );

$bs_client = new \Wpdocs\Http\BookStackClient( 'https://docs.example.test', 'tid', 'tsec', 6 );
$bs_res    = $bs_client->page( 77 );
$assert( ! empty( $bs_res['ok'] ), 'WD-02: BookStackClient::page() succeeds via wp_safe_remote_get' );
$assert( empty( $GLOBALS['__wd_ra_raw_http_calls'] ), 'WD-02: BookStackClient never calls raw wp_remote_get' );
$last_bs = end( $GLOBALS['__wd_ra_http_calls'] );
$assert( is_array( $last_bs ) && 0 === ( $last_bs['args']['redirection'] ?? -1 ) && true === ( $last_bs['args']['reject_unsafe_urls'] ?? false ), 'WD-02: BookStackClient passes redirection=0 and reject_unsafe_urls=true' );

// -----------------------------------------------------------------------------
// 3. WD-01: CocoBook::import_one() sanitizes HTML (Frontend::prepare_html) & preserves backslashes (wp_slash)
// -----------------------------------------------------------------------------
$imp = \Wpdocs\Import\CocoBook::import_one( 101, 77 );
$assert( true === $imp, 'WD-01: CocoBook::import_one() succeeds' );
$saved = $GLOBALS['__wd_ra_updated_posts'][101] ?? array();
$assert( false === stripos( (string) ( $saved['post_content'] ?? '' ), '<script' ), 'WD-01: strips <script> during one-shot import' );
$assert( false === stripos( (string) ( $saved['post_content'] ?? '' ), 'onclick=' ), 'WD-01: strips inline event handler during one-shot import' );
$assert( false !== strpos( (string) ( $saved['post_content'] ?? '' ), 'Wpdocs\\Plugin' ) && false !== strpos( (string) ( $saved['post_content'] ?? '' ), '\\d+' ), 'WD-01: wp_slash preserves code backslashes through wp_update_post()' );
$assert( false !== strpos( (string) ( $saved['post_content'] ?? '' ), 'https://docs.example.test/books/guide' ), 'WD-01: Frontend::prepare_html absolutizes relative links' );
$assert( false === stripos( (string) ( $saved['post_title'] ?? '' ), '<script' ) && false !== strpos( (string) ( $saved['post_title'] ?? '' ), 'Wpdocs\\Plugin' ), 'WD-01: sanitizes and slashes imported post_title' );

// -----------------------------------------------------------------------------
// 4. WD-03: Multisite Plugin::activate(true) & Plugin::deactivate(true) iterate all subsites
// -----------------------------------------------------------------------------
$GLOBALS['__wd_ra_multisite']     = true;
$GLOBALS['__wd_ra_blog']          = 1;
$GLOBALS['wpdb']->prefix          = 'wp_1_';
$GLOBALS['__wd_ra_flushed_blogs'] = array();
$GLOBALS['__wd_ra_dbdelta_sql']   = array();

\Wpdocs\Plugin::activate( true );
$assert( array( 1, 2, 3 ) === $GLOBALS['__wd_ra_flushed_blogs'], 'WD-03: Plugin::activate(true) visited blogs 1, 2, 3' );
$assert(
	! empty( $GLOBALS['__wd_ra_dbdelta_sql'][1] ) && ! empty( $GLOBALS['__wd_ra_dbdelta_sql'][2] ) && ! empty( $GLOBALS['__wd_ra_dbdelta_sql'][3] ),
	'WD-03: Plugin::activate(true) runs dbDelta table installation on every Multisite subsite'
);
$assert(
	! empty( $GLOBALS['__wd_ra_crons'][1]['wpdocs_check'] ) && ! empty( $GLOBALS['__wd_ra_crons'][2]['wpdocs_check'] ) && ! empty( $GLOBALS['__wd_ra_crons'][3]['wpdocs_check'] ),
	'WD-03: Plugin::activate(true) schedules wpdocs_check on every Multisite subsite'
);
$assert( 1 === $GLOBALS['__wd_ra_blog'], 'WD-03: Plugin::activate(true) restores original blog_id' );

$GLOBALS['__wd_ra_crons'] = array(
	1 => array( 'wpdocs_check' => true, 'giw_cron_sync' => true, 'wenpai_core_usage_beacon_wpdocs' => true ),
	2 => array( 'wpdocs_check' => true, 'giw_cron_sync' => true, 'wenpai_core_usage_beacon_wpdocs' => true ),
	3 => array( 'wpdocs_check' => true, 'giw_cron_sync' => true, 'wenpai_core_usage_beacon_wpdocs' => true ),
);
$GLOBALS['__wd_ra_flushed_blogs'] = array();
\Wpdocs\Plugin::deactivate( true );
$assert(
	empty( $GLOBALS['__wd_ra_crons'][1] ) && empty( $GLOBALS['__wd_ra_crons'][2] ) && empty( $GLOBALS['__wd_ra_crons'][3] ),
	'WD-03: Plugin::deactivate(true) clears cron hooks across all Multisite subsites'
);
$assert( array( 1, 2, 3 ) === $GLOBALS['__wd_ra_flushed_blogs'], 'WD-03: Plugin::deactivate(true) visited blogs 1, 2, 3' );
$assert( 1 === $GLOBALS['__wd_ra_blog'], 'WD-03: Plugin::deactivate(true) restores original blog_id' );

$plugin_src = (string) file_get_contents( $wpdocs_root . '/src/Plugin.php' );
$assert( false !== strpos( $plugin_src, 'public static function activate( bool $network_wide = false )' ), 'WD-03: Plugin::activate accepts $network_wide' );
$assert( false !== strpos( $plugin_src, 'switch_to_blog' ) && false !== strpos( $plugin_src, 'restore_current_blog' ), 'WD-03: Plugin::activate iterates subsites with switch_to_blog/restore_current_blog' );
$assert( false !== strpos( $entry_src, '\Wpdocs\Plugin::activate( (bool) $network_wide )' ), 'WD-03: wpdocs.php passes $network_wide to Plugin::activate' );
$assert( false !== strpos( $entry_src, '\Wpdocs\Plugin::deactivate( (bool) $network_wide )' ), 'WD-03: wpdocs.php passes $network_wide to Plugin::deactivate' );

// Cleanup temp test dir.
if ( is_dir( $wpdocs_tmp_root ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $wpdocs_tmp_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		if ( $f->isDir() ) {
			@rmdir( $f->getPathname() );
		} else {
			@unlink( $f->getPathname() );
		}
	}
	@rmdir( $wpdocs_tmp_root );
}

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED {$failed}\n" );
	exit( 1 );
}
echo "ALL PASS ({$passed} assertions)\n";
exit( 0 );
