<?php
/**
 * Unit tests for multi-provider Git support (Forgejo/Gitea, GitHub, GitLab),
 * legacy key migration, subgroup repo parsing, multi-repo preservation, and webhooks.
 *
 * Run: php tests/GitProviderTest.php
 *
 * @package Wpdocs
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['_test_options'] = array();

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $k ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
	}
	function sanitize_text_field( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
	function untrailingslashit( $s ) {
		return rtrim( (string) $s, '/\\' );
	}
	function esc_url_raw( $s ) {
		return trim( (string) $s );
	}
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( (array) $defaults, (array) $args );
	}
	function absint( $v ) {
		return abs( (int) $v );
	}
	function wp_generate_password( $len = 12 ) {
		return str_repeat( 'x', (int) $len );
	}
	function get_option( $k, $default = false ) {
		return array_key_exists( $k, $GLOBALS['_test_options'] ) ? $GLOBALS['_test_options'][ $k ] : $default;
	}
	function update_option( $k, $v ) {
		$GLOBALS['_test_options'][ $k ] = $v;
		return true;
	}
	function add_action() {}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public string $code;
		public string $message;
		public array $data;
		public function __construct( string $code = '', string $message = '', array $data = array() ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
	}
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private array $headers;
		private string $body;
		public function __construct( array $headers, string $body ) {
			$norm = array();
			foreach ( $headers as $k => $v ) {
				$norm[ strtolower( $k ) ] = $v;
			}
			$this->headers = $norm;
			$this->body    = $body;
		}
		public function get_header( string $key ) {
			return $this->headers[ strtolower( $key ) ] ?? null;
		}
		public function get_body(): string {
			return $this->body;
		}
		public function get_json_params() {
			return json_decode( $this->body, true );
		}
	}
}

if ( ! class_exists( 'GIW_Utils' ) ) {
	class GIW_Utils {
		public static function log( $msg ) {
			unset( $msg );
		}
	}
}

require_once dirname( __DIR__ ) . '/src/Compat/Legacy.php';
require_once dirname( __DIR__ ) . '/src/Settings.php';
require_once dirname( __DIR__ ) . '/src/Git/Host.php';
require_once dirname( __DIR__ ) . '/lib/git-it-write/includes/provider.php';
require_once dirname( __DIR__ ) . '/lib/git-it-write/includes/webhook.php';

$fail = 0;
$assert_eq = static function ( $expected, $actual, string $label ) use ( &$fail ): void {
	if ( $expected === $actual ) {
		echo "OK  $label\n";
	} else {
		echo "FAIL $label (expected=" . var_export( $expected, true ) . ', actual=' . var_export( $actual, true ) . ")\n";
		++$fail;
	}
};

// 1. Legacy git_forgejo_* migration -> git_provider/git_host_url/git_token.
$GLOBALS['_test_options'] = array(
	'wpdocs_settings' => array(
		'content_mode'      => 'git',
		'git_forgejo_url'   => 'https://feicode.com/',
		'git_forgejo_token' => 'tok_123',
	),
);
\Wpdocs\Settings::maybe_migrate_git_keys();
$assert_eq( 'forgejo', \Wpdocs\Settings::git_provider(), 'legacy migration defaults provider to forgejo' );
$assert_eq( 'https://feicode.com', \Wpdocs\Settings::get( 'git_host_url' ), 'legacy url migrated to git_host_url' );
$assert_eq( 'https://feicode.com', \Wpdocs\Settings::get( 'git_forgejo_url' ), 'legacy alias git_forgejo_url still resolves' );
$assert_eq( 'tok_123', \Wpdocs\Settings::get( 'git_token' ), 'legacy token migrated to git_token' );
$assert_eq( false, isset( $GLOBALS['_test_options']['wpdocs_settings']['git_forgejo_url'] ), 'stored option dropped legacy key' );

// 2. Forgejo URLs & headers.
$assert_eq(
	'https://feicode.com/api/v1/repos/WenPai-org/wpdocs/git/trees/main?recursive=1',
	GIW_Provider::tree_url( 'WenPai-org', 'wpdocs', 'main' ),
	'Forgejo tree_url'
);
$assert_eq(
	'https://feicode.com/WenPai-org/wpdocs/raw/branch/main/docs/intro.md',
	GIW_Provider::raw_url( 'WenPai-org', 'wpdocs', 'main', '/docs/intro.md' ),
	'Forgejo raw_url'
);
$assert_eq(
	array( 'Authorization' => 'token tok_123' ),
	GIW_Provider::auth_headers(),
	'Forgejo auth header'
);

// 3. GitHub URLs (github.com vs Enterprise) & empty-token public repo handling.
$GLOBALS['_test_options']['wpdocs_settings'] = array(
	'content_mode' => 'git',
	'git_provider' => 'github',
	'git_host_url' => 'https://github.com',
	'git_token'    => '',
);
$assert_eq( 'https://api.github.com', GIW_Provider::api_base(), 'GitHub.com API base' );
$assert_eq(
	'https://raw.githubusercontent.com/WenPai-org/wpdocs/main/README.md',
	GIW_Provider::raw_url( 'WenPai-org', 'wpdocs', 'main', 'README.md' ),
	'GitHub.com raw_url uses raw.githubusercontent.com'
);
$assert_eq(
	array( 'Accept' => 'application/vnd.github+json' ),
	GIW_Provider::auth_headers(),
	'GitHub empty token omits Authorization header'
);
$GLOBALS['_test_options']['wpdocs_settings']['git_host_url'] = 'https://ghe.example.com';
$GLOBALS['_test_options']['wpdocs_settings']['git_token']    = 'ghp_abc';
$assert_eq( 'https://ghe.example.com/api/v3', GIW_Provider::api_base(), 'GitHub Enterprise API base' );
$assert_eq( 'Bearer ghp_abc', GIW_Provider::auth_headers()['Authorization'] ?? '', 'GitHub Bearer header' );

// 4. GitLab subgroup URLs, ref propagation & multi-repo preservation on simple save!
$GLOBALS['_test_options']['wpdocs_settings'] = array(
	'content_mode'     => 'git',
	'git_provider'     => 'gitlab',
	'git_host_url'     => 'https://gitlab.example.com',
	'git_token'        => 'glpat_xyz',
	'git_repositories' => array(
		1 => array( 'username' => 'old', 'repository' => 'one', 'branch' => 'main', 'folder' => '' ),
		2 => array( 'username' => 'keep-team', 'repository' => 'second-repo', 'branch' => 'docs', 'folder' => 'zh' ),
	),
);
\Wpdocs\Settings::save(
	array(
		'content_mode'    => 'git',
		'git_repo_slug'   => 'org/sub-group/handbook',
		'git_repo_branch' => 'release/v2',
		'git_repo_folder' => 'content',
	)
);
$repos = \Wpdocs\Settings::git_repositories();
$assert_eq( 'org/sub-group', $repos[1]['username'] ?? '', 'GitLab subgroup parsed into username' );
$assert_eq( 'handbook', $repos[1]['repository'] ?? '', 'GitLab repo name parsed' );
$assert_eq( 'keep-team', $repos[2]['username'] ?? '', 'Secondary repo [2] preserved on simple form save' );
$assert_eq(
	'https://gitlab.example.com/api/v4/projects/org%2Fsub-group%2Fhandbook/repository/tree?ref=release%2Fv2&recursive=true&per_page=100&page=1',
	GIW_Provider::tree_url( 'org/sub-group', 'handbook', 'release/v2' ),
	'GitLab tree_url encodes subgroup and branch ref'
);
$assert_eq(
	'https://gitlab.example.com/org/sub-group/handbook/-/raw/release/v2/guide.md',
	GIW_Provider::raw_url( 'org/sub-group', 'handbook', 'release/v2', 'guide.md' ),
	'GitLab raw_url'
);

// 5. Webhook verification across GitHub, GitLab, and Forgejo + tamper rejection.
$secret  = 'whsec_test_secret_99';
$GLOBALS['_test_options']['wpdocs_settings']['git_webhook_secret'] = $secret;
$payload = '{"repository":{"full_name":"WenPai-org/wpdocs"}}';
$gh_sig  = 'sha256=' . hash_hmac( 'sha256', $payload, $secret );

$req_gh_ok = new WP_REST_Request(
	array( 'User-Agent' => 'GitHub-Hookshot/1', 'X-GitHub-Event' => 'push', 'X-Hub-Signature-256' => $gh_sig ),
	$payload
);
$assert_eq( 'github', GIW_Webhook::verify_request( $req_gh_ok ), 'GitHub valid HMAC signature accepted' );

$req_gh_bad = new WP_REST_Request(
	array( 'User-Agent' => 'GitHub-Hookshot/1', 'X-GitHub-Event' => 'push', 'X-Hub-Signature-256' => 'sha256=' . str_repeat( '0', 64 ) ),
	$payload
);
$assert_eq( true, is_wp_error( GIW_Webhook::verify_request( $req_gh_bad ) ), 'GitHub tampered signature rejected' );

$gl_payload = '{"project":{"path_with_namespace":"org/sub-group/handbook"}}';
$req_gl_ok  = new WP_REST_Request(
	array( 'User-Agent' => 'GitLab/17', 'X-Gitlab-Event' => 'Push Hook', 'X-Gitlab-Token' => $secret ),
	$gl_payload
);
$assert_eq( 'gitlab', GIW_Webhook::verify_request( $req_gl_ok ), 'GitLab valid token accepted' );
$assert_eq( 'org/sub-group/handbook', GIW_Provider::webhook_repo_name( json_decode( $gl_payload, true ) ), 'GitLab subgroup webhook repo extracted' );

$fj_sig    = hash_hmac( 'sha256', $payload, $secret );
$req_fj_ok = new WP_REST_Request(
	array( 'User-Agent' => 'Forgejo/9', 'X-Forgejo-Event' => 'push', 'X-Forgejo-Signature' => $fj_sig ),
	$payload
);
$assert_eq( 'forgejo', GIW_Webhook::verify_request( $req_fj_ok ), 'Forgejo valid HMAC signature accepted' );

exit( $fail > 0 ? 1 : 0 );
