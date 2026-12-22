<?php
/**
 * Offline unit tests for WPDocs PluginCore UpdaterClient, EcoServiceGuard, and wpdocs/status.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'WPDOCS_VERSION', '0.3.0' );
define( 'WPDOCS_FILE', dirname( __DIR__ ) . '/wpdocs.php' );
define( 'WPDOCS_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['wpdocs_pc_filters']    = array();
$GLOBALS['wpdocs_pc_actions']    = array();
$GLOBALS['wpdocs_pc_options']    = array();
$GLOBALS['wpdocs_pc_transients'] = array();
$GLOBALS['wpdocs_pc_overrides']  = array();
$GLOBALS['wpdocs_pc_is_admin']   = true;

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		/** @var mixed */
		private $data;

		/** @param mixed $data */
		public function __construct( string $code = '', string $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->message;
		}
		/** @return mixed */
		public function get_error_data() {
			return $this->data;
		}
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function wp_kses_post( string $html ): string {
	return (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
}
function sanitize_key( string $key ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $key ) );
}
function wp_parse_url( string $url, int $component = -1 ) {
	return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
}
function wp_json_encode( $value ) {
	return json_encode( $value );
}
function add_filter( string $tag, $cb, int $priority = 10, int $args = 1 ): bool {
	$GLOBALS['wpdocs_pc_filters'][ $tag ][] = array( $cb, $priority, $args );
	return true;
}
function add_action( string $tag, $cb, int $priority = 10, int $args = 1 ): bool {
	$GLOBALS['wpdocs_pc_actions'][ $tag ][] = array( $cb, $priority, $args );
	return true;
}
function apply_filters( string $tag, $value, ...$extra ) {
	unset( $extra );
	if ( array_key_exists( $tag, $GLOBALS['wpdocs_pc_overrides'] ) ) {
		return $GLOBALS['wpdocs_pc_overrides'][ $tag ];
	}
	return $value;
}
function current_user_can( string $cap ): bool {
	return 'manage_options' === $cap && ! empty( $GLOBALS['wpdocs_pc_is_admin'] );
}
function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['wpdocs_pc_options'] ) ? $GLOBALS['wpdocs_pc_options'][ $key ] : $default;
}
function update_option( string $key, $value, $autoload = null ): bool {
	unset( $autoload );
	$GLOBALS['wpdocs_pc_options'][ $key ] = $value;
	return true;
}
function get_site_transient( string $key ) {
	return array_key_exists( $key, $GLOBALS['wpdocs_pc_transients'] ) ? $GLOBALS['wpdocs_pc_transients'][ $key ] : false;
}
function set_site_transient( string $key, $value, int $ttl = 0 ): bool {
	unset( $ttl );
	$GLOBALS['wpdocs_pc_transients'][ $key ] = $value;
	return true;
}
function delete_site_transient( string $key ): bool {
	unset( $GLOBALS['wpdocs_pc_transients'][ $key ] );
	return true;
}
function is_multisite(): bool {
	return false;
}
function get_current_blog_id(): int {
	return 1;
}
$GLOBALS["wpdocs_pc_categories"] = array();
$GLOBALS["wpdocs_pc_abilities"]  = array();
if ( ! defined( "WP_CONTENT_DIR" ) ) {
	define( "WP_CONTENT_DIR", sys_get_temp_dir() . "/wpdocs-pc-test-" . getmypid() );
}
if ( ! defined( "HOUR_IN_SECONDS" ) ) {
	define( "HOUR_IN_SECONDS", 3600 );
}
function wp_has_ability_category( string $slug ): bool {
	return isset( $GLOBALS["wpdocs_pc_categories"][ $slug ] );
}
function wp_register_ability_category( string $slug, array $args ): array {
	$GLOBALS["wpdocs_pc_categories"][ $slug ] = $args;
	return $args;
}
function wp_has_ability( string $name ): bool {
	return isset( $GLOBALS["wpdocs_pc_abilities"][ $name ] );
}
function wp_register_ability( string $name, array $args ): array {
	$GLOBALS["wpdocs_pc_abilities"][ $name ] = $args;
	return $args;
}
function wp_next_scheduled( string $hook ) {
	unset( $hook );
	return false;
}
function wp_schedule_event( int $ts, string $rec, string $hook ): bool {
	unset( $ts, $rec, $hook );
	return true;
}
function wp_unschedule_event( int $ts, string $hook ): bool {
	unset( $ts, $hook );
	return true;
}
function untrailingslashit( string $v ): string {
	return rtrim( $v, "/\\" );
}
function trailingslashit( string $v ): string {
	return rtrim( $v, "/\\" ) . "/";
}
function esc_url_raw( string $v ): string {
	return trim( $v );
}
function wp_parse_args( $args, array $defaults = array() ): array {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}
function absint( $val ): int {
	return abs( (int) $val );
}
function plugin_basename( string $file ): string {
	return 'wpdocs/' . basename( $file );
}

require_once WPDOCS_DIR . 'lib/wenpai-admin-ui/core/load.php';
wenpai_plugin_core_boot();
require_once WPDOCS_DIR . 'src/EcoServices.php';
require_once WPDOCS_DIR . 'src/Updater.php';

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
		echo "PASS: {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

// 1. Canonical EcosystemCatalog validation & EcoServiceGuard rules.
$catalog_ids = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
foreach ( \Wpdocs\EcoServices::DECLARED_SERVICES as $sid ) {
	$assert( in_array( $sid, $catalog_ids, true ), "declared service {$sid} exists in EcosystemCatalog" );
}

$guard = \Wpdocs\EcoServices::guard( true );
$assert( $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard, 'EcoServices::guard() returns EcoServiceGuard' );
$assert( true === \Wpdocs\EcoServices::is_enabled( 'wpbridge_updates' ), 'wpbridge_updates enabled by default' );
$assert( true === \Wpdocs\EcoServices::is_enabled( 'cocobook_kb_mcp' ), 'cocobook_kb_mcp enabled by default' );
$assert( true === \Wpdocs\EcoServices::is_enabled( 'wpmind_ai_gateway' ), 'wpmind_ai_gateway enabled by default' );

$tier0_err = $guard->set_service_enabled( 'wpbridge_updates', false );
$assert( is_wp_error( $tier0_err ) && 'wenpai_tier0_locked' === $tier0_err->get_error_code(), 'EcoServiceGuard locks Tier-0 wpbridge_updates' );

$toggled = $guard->set_service_enabled( 'cocobook_kb_mcp', false );
$assert( is_array( $toggled ) && false === \Wpdocs\EcoServices::is_enabled( 'cocobook_kb_mcp' ), 'Tier-3 cocobook_kb_mcp can be paused losslessly' );
$guard->set_service_enabled( 'cocobook_kb_mcp', true );
$assert( true === \Wpdocs\EcoServices::is_enabled( 'cocobook_kb_mcp' ), 'Tier-3 cocobook_kb_mcp can be re-enabled' );

// 2. Updater delegates to PluginCore UpdaterClient and handles update check.
$fake_sha  = str_repeat( 'a', 64 );
$transport = static function ( string $url, array $args ) use ( $fake_sha ): array {
	$method = strtoupper( (string) ( $args["method"] ?? "GET" ) );
	if ( 'POST' === $method && false !== strpos( $url, '/update-check' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => (string) json_encode(
				array(
					'plugins' => array(
						'wpdocs/wpdocs.php' => array(
							'id'           => 'updates.wenpai.net/wpdocs',
							'slug'         => 'wpdocs',
							'version'      => '0.4.0',
							'url'          => 'https://wpcy.com/document',
							'package'      => 'https://updates.wenpai.net/packages/wpdocs-0.4.0.zip',
							'sha256'       => $fake_sha,
							'requires'     => '6.0',
							'tested'       => '6.9',
							'requires_php' => '8.0',
						),
					),
				)
			),
		);
	}
	if ( 'GET' === $method && false !== strpos( $url, '/plugins/wpdocs/info' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => (string) json_encode(
				array(
					'name'     => '文派文档',
					'slug'     => 'wpdocs',
					'version'  => '0.4.0',
					'homepage' => 'https://wpcy.com/document',
					'sections' => array(
						'changelog' => '<p>Added PluginCore</p><script>alert(1)</script>',
					),
				)
			),
		);
	}
	return array( 'response' => array( 'code' => 404 ), 'body' => '{}' );
};

$updater = new \Wpdocs\Updater(
	'wpdocs/wpdocs.php',
	'0.3.0',
	array(
		'transport'    => $transport,
		'plugins_root' => dirname( WPDOCS_DIR ),
	)
);
$assert( $updater->is_registered(), 'Updater registers WordPress hooks' );
$assert( $updater->client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'Updater delegates to PluginCore UpdaterClient' );
$assert( ! empty( $GLOBALS['wpdocs_pc_filters']['update_plugins_updates.wenpai.net'] ), 'hooks update_plugins_updates.wenpai.net' );
$assert( ! empty( $GLOBALS['wpdocs_pc_filters']['upgrader_pre_download'] ), 'hooks upgrader_pre_download integrity guard' );

$upd = $updater->check_update( false, array( 'Version' => '0.3.0' ), 'wpdocs/wpdocs.php', array( 'zh_CN' ) );
$assert( is_object( $upd ) && '0.4.0' === ( $upd->new_version ?? '' ) && $fake_sha === ( $upd->sha256 ?? '' ), 'check_update returns version and sha256 via UpdaterClient' );

// 3. plugin_info sanitizes HTML sections with wp_kses_post.
$info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'wpdocs' ) );
$assert( is_object( $info ) && isset( $info->sections['changelog'] ), 'plugin_info returns changelog section' );
$changelog = is_object( $info ) ? (string) ( $info->sections['changelog'] ?? '' ) : '';
$assert( false !== strpos( $changelog, 'Added PluginCore' ) && false === strpos( $changelog, '<script>' ), 'plugin_info strips script tags via wp_kses_post' );

// 4. Override hooks yield cleanly.
$GLOBALS['wpdocs_pc_filters']   = array();
$GLOBALS['wpdocs_pc_overrides'] = array( 'wpdocs_updater_override' => true );
$y1                             = new \Wpdocs\Updater( 'wpdocs/wpdocs.php', '0.3.0' );
$assert( ! $y1->is_registered() && empty( $GLOBALS['wpdocs_pc_filters']['update_plugins_updates.wenpai.net'] ), 'yields on wpdocs_updater_override' );

$GLOBALS['wpdocs_pc_filters']   = array();
$GLOBALS['wpdocs_pc_overrides'] = array( 'wenpai_updater_override' => true );
$y2                             = new \Wpdocs\Updater( 'wpdocs/wpdocs.php', '0.3.0' );
$assert( ! $y2->is_registered() && empty( $GLOBALS['wpdocs_pc_filters']['update_plugins_updates.wenpai.net'] ), 'yields on wenpai_updater_override' );
$GLOBALS['wpdocs_pc_overrides'] = array();

// 5. WP 6.9+ Core Ability wpdocs/status reports EcoServiceGuard & PluginCore state with zero secrets.
require_once WPDOCS_DIR . "src/Compat/Legacy.php";
require_once WPDOCS_DIR . "src/Cache.php";
require_once WPDOCS_DIR . "src/Settings.php";
require_once WPDOCS_DIR . "src/Client.php";
require_once WPDOCS_DIR . "src/Abilities.php";

\Wpdocs\Abilities::reset();
\Wpdocs\Abilities::register();
\Wpdocs\Abilities::register_category();
\Wpdocs\Abilities::register_abilities();
$assert( isset( $GLOBALS["wpdocs_pc_categories"]["wpdocs"] ), "registers wpdocs ability category" );
$assert( isset( $GLOBALS["wpdocs_pc_abilities"]["wpdocs/status"] ), "registers wpdocs/status ability" );

$GLOBALS["wpdocs_pc_is_admin"] = false;
$assert( false === \Wpdocs\Abilities::permission_manage_options(), "wpdocs/status denies non-admin" );
$denied = \Wpdocs\Abilities::execute_status();
$assert( is_wp_error( $denied ) && "wpdocs_forbidden" === $denied->get_error_code(), "wpdocs/status returns WP_Error for non-admin" );

$GLOBALS["wpdocs_pc_is_admin"] = true;
$status = \Wpdocs\Abilities::execute_status();
$assert( is_array( $status ) && "0.3.0" === ( $status["plugin_version"] ?? "" ), "wpdocs/status returns plugin_version" );
$assert( true === ( $status["updater_via_plugincore"] ?? false ), "wpdocs/status reports updater_via_plugincore=true" );
$assert( "" !== ( $status["core_version"] ?? "" ), "wpdocs/status reports non-empty core_version" );
$assert(
	true === ( $status["eco_services"]["wpbridge_updates"] ?? false )
	&& true === ( $status["eco_services"]["cocobook_kb_mcp"] ?? false )
	&& true === ( $status["eco_services"]["wpmind_ai_gateway"] ?? false ),
	"wpdocs/status exposes canonical EcoServiceGuard states"
);
$encoded = strtolower( (string) json_encode( $status ) );
$assert(
	false === strpos( $encoded, "token_secret" )
	&& false === strpos( $encoded, "refresh_secret" )
	&& false === strpos( $encoded, "git_forgejo_token" ),
	"wpdocs/status leaks zero credential keys"
);

echo "Summary: {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
