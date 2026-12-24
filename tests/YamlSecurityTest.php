<?php
/**
 * Security regression tests for bundled symfony/yaml dependency & GIW YAML consumers.
 *
 * Guards against regression to vulnerable symfony/yaml < 5.4.56
 * (CVE-2026-45133, CVE-2026-45304, CVE-2026-45305, CVE-2026-109413, CVE-2026-123792)
 * and verifies GIW_Parsedown front matter + GIW_Repo_Config .giw.yml parsing.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/../' );

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_array( $args ) ) {
			return array_merge( $defaults, $args );
		}
		return $defaults;
	}
}

if ( ! class_exists( 'Git_It_Write' ) ) {
	class Git_It_Write {
		public static function general_settings() {
			return array(
				'default_post_type'   => 'docs',
				'default_post_author' => 2,
			);
		}
	}
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../lib/git-it-write/includes/parsedown.php';
require_once __DIR__ . '/../lib/git-it-write/includes/repo-config.php';

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

$failures = 0;
$total    = 0;
$assert   = static function ( bool $cond, string $msg ) use ( &$failures, &$total ): void {
	++$total;
	if ( $cond ) {
		echo "ok {$msg}\n";
	} else {
		++$failures;
		fwrite( STDERR, "FAIL {$msg}\n" );
	}
};

// 1. Verify bundled vendor/composer/installed.json has patched symfony/yaml >= 5.4.56.
$installed_raw = (string) file_get_contents( __DIR__ . '/../vendor/composer/installed.json' );
$installed     = json_decode( $installed_raw, true );
$packages      = is_array( $installed['packages'] ?? null ) ? $installed['packages'] : array();
$yaml_ver      = '';
foreach ( $packages as $pkg ) {
	if ( is_array( $pkg ) && 'symfony/yaml' === ( $pkg['name'] ?? '' ) ) {
		$yaml_ver = ltrim( (string) ( $pkg['version'] ?? '' ), 'vV' );
		break;
	}
}
$assert( '' !== $yaml_ver && version_compare( $yaml_ver, '5.4.56', '>=' ), "bundled symfony/yaml ({$yaml_ver}) >= 5.4.56" );

// 2. Verify GIW_Parsedown parses front matter + markdown body cleanly.
$md  = "---\ntitle: Quick Start\nmenu_order: 7\ntaxonomy:\n  docs_category:\n    - Guides\n---\n# Hello\n\nBody text.\n";
$pd  = new GIW_Parsedown();
$res = $pd->parse_content( $md );
$assert( 'Quick Start' === ( $res['front_matter']['title'] ?? '' ), 'GIW_Parsedown parses front matter title' );
$assert( 7 === ( $res['front_matter']['menu_order'] ?? 0 ), 'GIW_Parsedown parses front matter menu_order' );
$assert( array( 'Guides' ) === ( $res['front_matter']['taxonomy']['docs_category'] ?? array() ), 'GIW_Parsedown parses nested taxonomy list' );
$assert( false !== strpos( (string) ( $res['markdown'] ?? '' ), '# Hello' ), 'GIW_Parsedown preserves markdown body' );

// 3. Verify GIW_Repo_Config::load() parses .giw.yml and merges global defaults.
$tmp_dir = sys_get_temp_dir() . '/wpdocs-yaml-test-' . uniqid( '', true );
mkdir( $tmp_dir, 0755, true );
file_put_contents( $tmp_dir . '/.giw.yml', "folder: docs\nbranch: main\npost_type: doc_article\n" );
try {
	$cfg = GIW_Repo_Config::load( $tmp_dir );
	$assert( 'docs' === ( $cfg['folder'] ?? '' ) && 'main' === ( $cfg['branch'] ?? '' ), 'GIW_Repo_Config loads .giw.yml folder and branch' );
	$assert( 'doc_article' === ( $cfg['post_type'] ?? '' ) && 2 === ( $cfg['post_author'] ?? 0 ), 'GIW_Repo_Config merges .giw.yml over global defaults' );
} finally {
	@unlink( $tmp_dir . '/.giw.yml' );
	@rmdir( $tmp_dir );
}

// 4. Verify CVE-2026-45304 Billion Laughs & CVE-2026-109413 deep inline nesting are safely rejected.
$billion_laughs = "a: &a [x, x, x, x, x, x, x, x, x, x]\n"
	. "b: &b [*a, *a, *a, *a, *a, *a, *a, *a, *a, *a]\n"
	. "c: &c [*b, *b, *b, *b, *b, *b, *b, *b, *b, *b]\n"
	. "d: &d [*c, *c, *c, *c, *c, *c, *c, *c, *c, *c]\n"
	. "e: &e [*d, *d, *d, *d, *d, *d, *d, *d, *d, *d]\n"
	. "f: [*e, *e, *e, *e, *e, *e, *e, *e, *e, *e]\n";
$bl_blocked = false;
try {
	Yaml::parse( $billion_laughs );
} catch ( ParseException $e ) {
	$bl_blocked = true;
}
$assert( $bl_blocked, 'CVE-2026-45304 Billion Laughs alias bomb throws ParseException' );

$deep_inline = str_repeat( '[', 600 ) . '1' . str_repeat( ']', 600 );
$di_blocked  = false;
try {
	Yaml::parse( $deep_inline );
} catch ( ParseException $e ) {
	$di_blocked = true;
}
$assert( $di_blocked, 'CVE-2026-109413 deep inline nesting throws ParseException' );

echo "YamlSecurityTest: " . ( $total - $failures ) . "/{$total} passed\n";
exit( $failures > 0 ? 1 : 0 );
