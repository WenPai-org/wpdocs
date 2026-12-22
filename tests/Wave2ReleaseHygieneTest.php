<?php
/**
 * Offline unit tests for Wave 2 W2-8 release hygiene:
 *  1. Version 0.4.0 & header parity across wpdocs.php and readme.txt (including Domain Path: /languages).
 *  2. Composer PHP 8.0.0 platform lock, composer.lock production package PHP <= 8.0.0 check, and platform_check.php guard.
 *  3. Full gettext text-domain audit (zero missing 'wpdocs' domain) and languages/wpdocs.pot completeness.
 *  4. Core::unschedule() and uninstall.php clearing all 4 cron hooks (including giw_cron_sync).
 *
 * Run:
 *   php tests/Wave2ReleaseHygieneTest.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

$wpdocs_root     = dirname( __DIR__ );
$wpdocs_tmp_root = sys_get_temp_dir() . '/wpdocs-w2-hygiene-' . uniqid( '', true );
$wpdocs_content  = $wpdocs_tmp_root . '/wp-content';
mkdir( $wpdocs_content, 0755, true );

define( 'ABSPATH', $wpdocs_root . '/' );
define( 'WP_CONTENT_DIR', $wpdocs_content );
define( 'WP_UNINSTALL_PLUGIN', 'wpdocs/wpdocs.php' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['wpdocs_w2_cleared_hooks']     = array();
$GLOBALS['wpdocs_w2_deleted_options']   = array();
$GLOBALS['wpdocs_w2_deleted_transient'] = array();
$GLOBALS['wpdocs_w2_queries']           = array();
$GLOBALS['wpdocs_w2_table_exists']      = false;

function wp_clear_scheduled_hook( string $hook ): int {
	$GLOBALS['wpdocs_w2_cleared_hooks'][] = $hook;
	return 1;
}
function delete_option( string $option ): bool {
	$GLOBALS['wpdocs_w2_deleted_options'][] = $option;
	return true;
}
function delete_transient( string $transient ): bool {
	$GLOBALS['wpdocs_w2_deleted_transient'][] = $transient;
	return true;
}
function is_multisite(): bool {
	return false;
}
function get_current_blog_id(): int {
	return 1;
}

$GLOBALS['wpdb'] = new class() {
	public string $prefix  = 'wp_';
	public string $options = 'wp_options';

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( string $query, ...$args ): string {
		foreach ( $args as $arg ) {
			if ( false !== strpos( $query, '%d' ) ) {
				$query = (string) preg_replace( '/%d/', (string) (int) $arg, $query, 1 );
			} elseif ( false !== strpos( $query, '%s' ) ) {
				$query = (string) preg_replace( '/%s/', "'" . (string) $arg . "'", $query, 1 );
			}
		}
		return $query;
	}

	public function query( string $sql ): int {
		$GLOBALS['wpdocs_w2_queries'][] = $sql;
		return 1;
	}

	/** @return string|null */
	public function get_var( string $sql ): ?string {
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/i", $sql, $m ) ) {
			return ! empty( $GLOBALS['wpdocs_w2_table_exists'] ) ? $m[1] : null;
		}
		return null;
	}
};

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

// =========================================================================
// 1. Version 0.4.0 & header metadata parity
// =========================================================================
$plugin_src = (string) file_get_contents( $wpdocs_root . '/wpdocs.php' );
$readme_src = (string) file_get_contents( $wpdocs_root . '/readme.txt' );

$assert( 1 === preg_match( '/^\s*\*\s*Plugin Name:\s*文派文档\s*$/mu', $plugin_src ), 'wpdocs.php Plugin Name is pure Chinese 文派文档' );
$assert( 1 === preg_match( '/^\s*\*\s*Version:\s*0\.4\.0\s*$/m', $plugin_src ), 'wpdocs.php header Version is 0.4.0' );
$assert( 1 === preg_match( '/^\s*\*\s*Requires at least:\s*6\.0\s*$/m', $plugin_src ), 'wpdocs.php Requires at least is 6.0' );
$assert( 1 === preg_match( '/^\s*\*\s*Requires PHP:\s*8\.0\s*$/m', $plugin_src ), 'wpdocs.php Requires PHP is 8.0' );
$assert( 1 === preg_match( '/^\s*\*\s*Text Domain:\s*wpdocs\s*$/m', $plugin_src ), 'wpdocs.php Text Domain is wpdocs' );
$assert( 1 === preg_match( '/^\s*\*\s*Domain Path:\s*\/languages\s*$/m', $plugin_src ), 'wpdocs.php declares Domain Path: /languages' );
$assert( 1 === preg_match( '/^\s*\*\s*Update URI:\s*https:\/\/updates\.wenpai\.net\s*$/m', $plugin_src ), 'wpdocs.php preserves Update URI https://updates.wenpai.net' );
$assert( 1 === preg_match( "/define\(\s*'WPDOCS_VERSION',\s*'0\.4\.0'\s*\);/", $plugin_src ), 'WPDOCS_VERSION constant is 0.4.0' );

$assert( 1 === preg_match( '/^Stable tag:\s*0\.4\.0\s*$/m', $readme_src ), 'readme.txt Stable tag is 0.4.0' );
$assert( 1 === preg_match( '/^Requires at least:\s*6\.0\s*$/m', $readme_src ), 'readme.txt Requires at least is 6.0' );
$assert( 1 === preg_match( '/^Requires PHP:\s*8\.0\s*$/m', $readme_src ), 'readme.txt Requires PHP is 8.0' );
$assert( 1 === preg_match( '/== Changelog ==\s+= 0\.4\.0 =/s', $readme_src ), 'readme.txt top Changelog section is = 0.4.0 =' );

// =========================================================================
// 2. Composer PHP 8.0.0 platform lock & vendor compatibility
// =========================================================================
$composer_json = json_decode( (string) file_get_contents( $wpdocs_root . '/composer.json' ), true );
$composer_lock = json_decode( (string) file_get_contents( $wpdocs_root . '/composer.lock' ), true );

$assert( is_array( $composer_json ) && '8.0.0' === ( $composer_json['config']['platform']['php'] ?? '' ), 'composer.json locks config.platform.php to 8.0.0' );
$assert( true === ( $composer_json['config']['sort-packages'] ?? false ) && true === ( $composer_json['config']['optimize-autoloader'] ?? false ), 'composer.json retains sort-packages and optimize-autoloader' );
$assert( is_array( $composer_lock ) && '8.0.0' === ( $composer_lock['platform-overrides']['php'] ?? '' ), 'composer.lock records platform-overrides.php = 8.0.0' );

$php80_satisfies_constraint = static function ( string $constraint ): bool {
	foreach ( preg_split( '/\s*\|\|\s*|\s*\|\s*/', trim( $constraint ) ) ?: array() as $branch ) {
		$ok    = true;
		$parts = preg_split( '/\s*,\s*|\s+/', trim( $branch ) ) ?: array();
		foreach ( $parts as $token ) {
			$token = trim( $token );
			if ( '' === $token || '*' === $token ) {
				continue;
			}
			if ( preg_match( '/^\^(\d+)\.(\d+)(?:\.(\d+))?$/', $token, $m ) ) {
				$min = $m[1] . '.' . $m[2] . '.' . ( $m[3] ?? '0' );
				$max = ( (int) $m[1] + 1 ) . '.0.0';
				if ( ! version_compare( '8.0.0', $min, '>=' ) || ! version_compare( '8.0.0', $max, '<' ) ) {
					$ok = false;
				}
			} elseif ( preg_match( '/^(>=|>|<=|<|=)?\s*(\d+(?:\.\d+){0,2})$/', $token, $m ) ) {
				$op  = '' !== $m[1] ? $m[1] : '==';
				$ver = $m[2];
				if ( substr_count( $ver, '.' ) === 1 ) {
					$ver .= '.0';
				}
				if ( ! version_compare( '8.0.0', $ver, $op ) ) {
					$ok = false;
				}
			}
		}
		if ( $ok ) {
			return true;
		}
	}
	return false;
};

$locked_packages = is_array( $composer_lock['packages'] ?? null ) ? $composer_lock['packages'] : array();
$assert( count( $locked_packages ) > 0, 'composer.lock contains production packages' );
foreach ( $locked_packages as $pkg ) {
	$name    = (string) ( $pkg['name'] ?? 'unknown' );
	$php_req = (string) ( $pkg['require']['php'] ?? '' );
	if ( '' !== $php_req ) {
		$assert( $php80_satisfies_constraint( $php_req ), "composer.lock {$name} require.php ({$php_req}) compatible with PHP 8.0.0" );
	}
}

$platform_check = (string) file_get_contents( $wpdocs_root . '/vendor/composer/platform_check.php' );
$assert( false !== strpos( $platform_check, 'PHP_VERSION_ID >= 80000' ) && false === strpos( $platform_check, '80100' ), 'vendor/composer/platform_check.php enforces PHP >= 8.0.0 (not 8.1.0)' );

// =========================================================================
// 3. Gettext Text Domain audit & languages/wpdocs.pot completeness
// =========================================================================
$gettext_fns    = array( '__', '_e', '_x', '_ex', '_n', '_nx', 'esc_html__', 'esc_html_e', 'esc_html_x', 'esc_attr__', 'esc_attr_e', 'esc_attr_x' );
$bad_domain_loc = array();
$iter           = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $wpdocs_root ) );
foreach ( $iter as $file_info ) {
	$full = $file_info->getPathname();
	if ( '.php' !== substr( $full, -4 ) ) {
		continue;
	}
	$rel = ltrim( str_replace( '\\', '/', substr( $full, strlen( $wpdocs_root ) ) ), '/' );
	if ( preg_match( '#^(vendor|lib/wenpai-admin-ui|tests|prototypes|node_modules)/#', $rel ) ) {
		continue;
	}
	$tokens = token_get_all( (string) file_get_contents( $full ) );
	$count  = count( $tokens );
	for ( $i = 0; $i < $count; $i++ ) {
		if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! in_array( $tokens[ $i ][1], $gettext_fns, true ) ) {
			continue;
		}
		$prev = $i - 1;
		while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			--$prev;
		}
		if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON ), true ) ) {
			continue;
		}
		$j = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			++$j;
		}
		if ( $j >= $count || '(' !== $tokens[ $j ] ) {
			continue;
		}
		$depth = 1;
		$args  = array( '' );
		$k     = $j + 1;
		while ( $k < $count && $depth > 0 ) {
			$tk  = $tokens[ $k ];
			$str = is_array( $tk ) ? $tk[1] : $tk;
			if ( '(' === $str || '[' === $str ) {
				++$depth;
			} elseif ( ')' === $str || ']' === $str ) {
				--$depth;
				if ( 0 === $depth ) {
					break;
				}
			} elseif ( ',' === $str && 1 === $depth ) {
				$args[] = '';
				++$k;
				continue;
			}
			$args[ count( $args ) - 1 ] .= $str;
			++$k;
		}
		$last_arg = trim( (string) end( $args ) );
		if ( "'wpdocs'" !== $last_arg && '"wpdocs"' !== $last_arg ) {
			$bad_domain_loc[] = "{$rel}:{$tokens[$i][2]}";
		}
	}
}
$assert( empty( $bad_domain_loc ), 'zero gettext calls missing wpdocs text domain' );

$pot_path = $wpdocs_root . '/languages/wpdocs.pot';
$assert( is_file( $pot_path ) && filesize( $pot_path ) > 10000, 'languages/wpdocs.pot exists and is non-empty' );
$pot_src = is_file( $pot_path ) ? (string) file_get_contents( $pot_path ) : '';
$assert( false !== strpos( $pot_src, 'Project-Id-Version: 文派文档 0.4.0' ), 'wpdocs.pot records Project-Id-Version 0.4.0' );
$assert( false !== strpos( $pot_src, 'X-Domain: wpdocs' ), 'wpdocs.pot records X-Domain: wpdocs' );
$assert( false === strpos( $pot_src, 'gapp-' ), 'wpdocs.pot contains zero worktree directory leak' );
$assert( false !== strpos( $pot_src, 'msgid "Unsupported image format."' ), 'wpdocs.pot includes publisher.php Unsupported image format string' );
$assert( false !== strpos( $pot_src, 'msgid "Could not create temporary file."' ), 'wpdocs.pot includes publisher.php temporary file error string' );

// =========================================================================
// 4. Core::unschedule() & uninstall.php cron cleanup (including giw_cron_sync)
// =========================================================================
require_once $wpdocs_root . '/src/Compat/Legacy.php';
require_once $wpdocs_root . '/src/Cache.php';
require_once $wpdocs_root . '/src/Settings.php';
require_once $wpdocs_root . '/src/Client.php';
require_once $wpdocs_root . '/src/Catalog.php';
require_once $wpdocs_root . '/src/Bind/Repository.php';
require_once $wpdocs_root . '/src/Core.php';

$expected_hooks = array(
	'wpdocs_check',
	'wpdocs_sync_legacy',
	'wpdocs_catalog_rebuild',
	'giw_cron_sync',
);

$GLOBALS['wpdocs_w2_cleared_hooks'] = array();
\Wpdocs\Core::unschedule();
foreach ( $expected_hooks as $hook_name ) {
	$assert( in_array( $hook_name, $GLOBALS['wpdocs_w2_cleared_hooks'], true ), "Core::unschedule() clears {$hook_name}" );
}

// Verify Repository::list/count guard when per-site table is absent.
$GLOBALS['wpdocs_w2_table_exists'] = false;
$assert( array() === \Wpdocs\Bind\Repository::list() && 0 === \Wpdocs\Bind\Repository::count( 'active' ), 'Bind\\Repository::list/count safely return empty when table is absent' );

$GLOBALS['wpdocs_w2_cleared_hooks']     = array();
$GLOBALS['wpdocs_w2_deleted_options']   = array();
$GLOBALS['wpdocs_w2_deleted_transient'] = array();
$GLOBALS['wpdocs_w2_queries']           = array();

require $wpdocs_root . '/uninstall.php';
foreach ( $expected_hooks as $hook_name ) {
	$assert( in_array( $hook_name, $GLOBALS['wpdocs_w2_cleared_hooks'], true ), "uninstall.php clears {$hook_name}" );
}
$assert( in_array( 'wpdocs_cat_rebuild_lock', $GLOBALS['wpdocs_w2_deleted_transient'], true ), 'uninstall.php deletes wpdocs_cat_rebuild_lock transient' );
$assert( in_array( 'wpdocs_settings', $GLOBALS['wpdocs_w2_deleted_options'], true ), 'uninstall.php deletes wpdocs_settings option' );

@rmdir( $wpdocs_content . '/cache' );
@rmdir( $wpdocs_content );
@rmdir( $wpdocs_tmp_root );

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED {$failed}\n" );
	exit( 1 );
}
echo "ALL PASS ({$passed} assertions)\n";
exit( 0 );
