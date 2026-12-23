<?php
/**
 * Bootstrap.
 *
 * @package Wpdocs
 */

namespace Wpdocs;

use Wpdocs\Admin\Menu;
use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Compat\Legacy;
use Wpdocs\Redirect\Listener;
use Wpdocs\Redirect\Repository as RedirectRepo;
use Wpdocs\Rest\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/** @var bool */
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Legacy::register_aliases();
		MultisiteStore::register_hooks();
		Telemetry::init();
		if ( defined( 'WPINC' ) && function_exists( 'add_action' ) && function_exists( 'did_action' ) && ! did_action( 'init' ) ) {
			add_action( 'init', array( Telemetry::class, 'register_suite' ), 5 );
		} else {
			Telemetry::register_suite();
		}
		Updater::register_default();
		Core::init();
		Listener::register();
		\Wpdocs\Git\Bootstrap::maybe_boot();
		\Wpdocs\Demo\DemoCliCommand::register();
		add_action( 'admin_init', array( RedirectRepo::class, 'install' ) );
		add_action( 'admin_init', array( BindRepo::class, 'install' ) );
		add_action( 'rest_api_init', array( Controller::class, 'register' ) );
		if ( is_admin() ) {
			Menu::register();
			\Wpdocs\Admin\MultisiteUI::register();
		}
	}

	public static function activate(): void {
		RedirectRepo::install( true );
		BindRepo::install( true );
		Core::ensure_schedule();
		flush_rewrite_rules( false );
	}

	public static function deactivate(): void {
		Core::unschedule();
		flush_rewrite_rules( false );
	}
}
