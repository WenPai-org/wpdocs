<?php
/**
 * WP-CLI `wp wpdocs demo <seed|reset|status>` command (DEMO-STD-2026-21).
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Demo;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class DemoCliCommand {

	/**
	 * Register `wp wpdocs demo` command when running under WP-CLI.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'wpdocs demo', self::class );
		}
	}

	/**
	 * Seed synthetic demo fixtures for WPDocs.
	 *
	 * ## OPTIONS
	 *
	 * [--state=<state>]
	 * : Target demo preset (`empty`, `demo`, `error`, `multisite`).
	 * ---
	 * default: demo
	 * ---
	 *
	 * [--allow-prod]
	 * : Override production environment guard when explicitly intended.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative flags.
	 */
	public function seed( array $args, array $assoc_args ): void {
		unset( $args );
		$state      = isset( $assoc_args['state'] ) ? (string) $assoc_args['state'] : DemoCatalog::STATE_DEMO;
		$allow_prod = isset( $assoc_args['allow-prod'] ) && false !== $assoc_args['allow-prod'];
		$result     = DemoFixtures::seed( $state, $allow_prod );

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}
		\WP_CLI::success( sprintf( '文派文档演示数据已写入（state=%s）。', (string) ( $result['state'] ?? $state ) ) );
	}

	/**
	 * Reset WPDocs options back to the pre-demo snapshot.
	 *
	 * ## OPTIONS
	 *
	 * [--allow-prod]
	 * : Override production environment guard when explicitly intended.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative flags.
	 */
	public function reset( array $args, array $assoc_args ): void {
		unset( $args );
		$allow_prod = isset( $assoc_args['allow-prod'] ) && false !== $assoc_args['allow-prod'];
		$result     = DemoFixtures::reset( $allow_prod );

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}
		\WP_CLI::success( sprintf( '文派文档已恢复演示前快照（还原 %d 项配置）。', (int) ( $result['restored_options'] ?? 0 ) ) );
	}

	/**
	 * Show current WPDocs demo fixture status.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative flags.
	 */
	public function status( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );
		\WP_CLI::line( (string) wp_json_encode( DemoFixtures::status() ) );
	}
}
