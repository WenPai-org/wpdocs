<?php
/**
 * Plugin Name:       文派文档
 * Plugin URI:        https://wpcy.com/document
 * Description:       文派文档（WPDocs）：连接站点文档内容来源（保留正文、文档站读取或 Git 写入），提供文档绑定、旧路径跳转与青册文档协同。
 * Version:           0.4.0
 * Requires at least: 6.0
 * Tested up to:      7.2
 * Requires PHP:      8.0
 * Author:            文派开源
 * Author URI:        https://wpcy.com
 * License:           GPL-2.0-or-later
 * Text Domain:       wpdocs
 * Domain Path:       /languages
 * Update URI:        https://updates.wenpai.net
 *
 * @package Wpdocs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	if ( function_exists( 'add_action' ) ) {
		add_action(
			'admin_notices',
			static function () {
				if ( function_exists( 'current_user_can' ) && ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				$msg = sprintf(
					/* translators: 1: Required PHP version, 2: Current PHP version. */
					__( '文派文档需要 PHP %1$s 及以上版本（当前为 PHP %2$s），插件已自动暂停加载。', 'wpdocs' ),
					'8.0',
					PHP_VERSION
				);
				echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
			}
		);
	}
	return;
}

define( 'WPDOCS_VERSION', '0.4.0' );
define( 'WPDOCS_FILE', __FILE__ );
define( 'WPDOCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPDOCS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Optional wp-config.php overrides:
 *   define( 'WPDOCS_BASE_URL', 'https://docs.cocobook.com' );
 *   define( 'WPDOCS_TOKEN_ID', '...' );
 *   define( 'WPDOCS_TOKEN_SECRET', '...' );
 * Legacy aliases COCOBOOK_DOCS_* still accepted via Compat\Legacy.
 */

$wpdocs_kit = WPDOCS_DIR . 'lib/wenpai-admin-ui/php/load.php';
if ( is_readable( $wpdocs_kit ) ) {
	require_once $wpdocs_kit;
}
$wpdocs_core = WPDOCS_DIR . 'lib/wenpai-admin-ui/core/load.php';
if ( is_readable( $wpdocs_core ) ) {
	require_once $wpdocs_core;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Wpdocs\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$rel  = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file = WPDOCS_DIR . 'src/' . $rel . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'wpdocs', false, dirname( plugin_basename( WPDOCS_FILE ) ) . '/languages' );
	},
	1
);

add_action(
	'plugins_loaded',
	static function (): void {
		\Wpdocs\Plugin::boot();
	},
	5
);

register_activation_hook(
	__FILE__,
	static function ( $network_wide = false ): void {
		\Wpdocs\Plugin::activate( (bool) $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	static function ( $network_wide = false ): void {
		\Wpdocs\Plugin::deactivate( (bool) $network_wide );
	}
);

// Bisheng Open Plugin Editable Contract v1.0 (zero lock-in; lazy path registration only).
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'bisheng_plugin_manifests', static function ( $manifests ) {
		if ( is_array( $manifests ) ) {
			$manifests['wpdocs'] = __DIR__ . '/bisheng.json';
		}
		return $manifests;
	} );
}
