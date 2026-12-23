<?php
/**
 * Settings storage with wp-config.php constant overrides.
 *
 * @package Wpdocs
 */

namespace Wpdocs;

use Wpdocs\Compat\Legacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read/write access to the plugin option `wpdocs_settings`.
 *
 * Content modes (上线方式):
 *  - keep      保留现有文章正文
 *  - cocobook  从 CocoBook / BookStack 读取（运行时换正文；可试点/全部）
 *  - git       从 Git（Forgejo/GitHub/GitLab/本地）导入 Markdown 写入文章（整合 Git it Write）
 *
 * Legacy `mode` off|pilot|all is kept as CocoBook rollout scope.
 *
 * @since 0.1.0
 */

require_once __DIR__ . '/SettingsSaveTrait.php';
if ( ! class_exists( MultisiteStore::class, false ) && is_readable( __DIR__ . '/MultisiteStore.php' ) ) {
	require_once __DIR__ . '/MultisiteStore.php';
}

final class Settings {
	use SettingsSaveTrait;

	public const OPTION = 'wpdocs_settings';

	/** Content source modes. */
	public const CONTENT_KEEP     = 'keep';
	public const CONTENT_COCOBOOK = 'cocobook';
	public const CONTENT_GIT      = 'git';

	/** CocoBook rollout (when content_mode = cocobook). */
	public const MODE_OFF   = 'off';
	public const MODE_PILOT = 'pilot';
	public const MODE_ALL   = 'all';

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'base_url'                => 'https://docs.cocobook.com',
			'token_id'                => '',
			'token_secret'            => '',
			'site_tag'                => '',
			'books'                   => array(),
			'bff_url'                 => 'https://comments.cyberforums.com',
			'content_mode'            => self::CONTENT_COCOBOOK,
			'mode'                    => self::MODE_PILOT,
			'pilot_post_ids'          => array(),
			'post_types'              => array( 'post' ),
			'new_page_prefix'         => '/document/',
			'page_ttl'                => 0, // 0 = never expire; refreshed only when CocoBook changes.
			'tree_url'                => '',
			'comments'                => true,
			'refresh_secret'          => '',
			'redirects'               => false, // 301 legacy WP paths to CocoBook (see Redirects).
			'comment_min_chars'       => 30, // Legacy comments shorter than this are not migrated.
			// Git import (ex-Git it Write; Forgejo/Gitea, GitHub, GitLab, or local directory).
			'git_provider'            => 'forgejo',
			'git_host_url'            => '',
			'git_token'               => '',
			'git_webhook_secret'      => '',
			'git_base_directory'      => '',
			'git_default_post_type'   => 'post',
			'git_default_post_author' => 1,
			'git_sync_interval'       => 'hourly',
			'git_repositories'        => array(),
			'suite_whitelabel_sync'   => false,
			'wpmind_ai_docs_enabled'  => true,
		);
	}

	/**
	 * All settings merged with defaults (constants not applied).
	 *
	 * @return array<string,mixed>
	 */
	public static function raw(): array {
		$saved = class_exists( MultisiteStore::class ) ? MultisiteStore::read_site_raw() : Legacy::get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		return self::migrate_git_keys( self::migrate_content_mode( $all ) );
	}

	/**
	 * Inspect field provenance and readonly flags via M2 MultisiteStore.
	 *
	 * @return array<string, array{value: mixed, source: string, readonly: bool}>
	 */
	public static function inspect_fields(): array {
		return class_exists( MultisiteStore::class ) ? MultisiteStore::inspect_fields() : array();
	}

	/**
	 * Derive content_mode from legacy mode=off when unset.
	 *
	 * @param array<string,mixed> $all Settings.
	 * @return array<string,mixed>
	 */
	private static function migrate_content_mode( array $all ): array {
		if ( empty( $all['content_mode'] ) || ! is_string( $all['content_mode'] ) ) {
			$m                   = (string) ( $all['mode'] ?? self::MODE_PILOT );
			$all['content_mode'] = self::MODE_OFF === $m ? self::CONTENT_KEEP : self::CONTENT_COCOBOOK;
		}
		if ( ! in_array( $all['content_mode'], array( self::CONTENT_KEEP, self::CONTENT_COCOBOOK, self::CONTENT_GIT ), true ) ) {
			$all['content_mode'] = self::CONTENT_COCOBOOK;
		}
		return $all;
	}

	/**
	 * Normalize legacy git_forgejo_* keys onto git_provider/git_host_url/git_token.
	 *
	 * @param array<string,mixed> $all Settings.
	 * @return array<string,mixed>
	 */
	public static function migrate_git_keys( array $all ): array {
		if ( '' === (string) ( $all['git_host_url'] ?? '' ) && '' !== (string) ( $all['git_forgejo_url'] ?? '' ) ) {
			$all['git_host_url'] = untrailingslashit( (string) $all['git_forgejo_url'] );
		} elseif ( '' !== (string) ( $all['git_host_url'] ?? '' ) ) {
			$all['git_host_url'] = untrailingslashit( (string) $all['git_host_url'] );
		}
		if ( '' === (string) ( $all['git_token'] ?? '' ) && '' !== (string) ( $all['git_forgejo_token'] ?? '' ) ) {
			$all['git_token'] = (string) $all['git_forgejo_token'];
		}
		$provider            = (string) ( $all['git_provider'] ?? '' );
		$all['git_provider'] = in_array( $provider, array( 'forgejo', 'github', 'gitlab' ), true ) ? $provider : 'forgejo';
		unset( $all['git_forgejo_url'], $all['git_forgejo_token'] );
		return $all;
	}

	/**
	 * Persist the git_* rename once so raw get_option consumers see the new keys.
	 */
	public static function maybe_migrate_git_keys(): void {
		$saved = Legacy::get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) || ( ! isset( $saved['git_forgejo_url'] ) && ! isset( $saved['git_forgejo_token'] ) ) ) {
			return;
		}
		if ( '' === (string) ( $saved['git_host_url'] ?? '' ) && '' !== (string) ( $saved['git_forgejo_url'] ?? '' ) ) {
			$saved['git_host_url'] = untrailingslashit( (string) $saved['git_forgejo_url'] );
		}
		if ( '' === (string) ( $saved['git_token'] ?? '' ) && '' !== (string) ( $saved['git_forgejo_token'] ?? '' ) ) {
			$saved['git_token'] = (string) $saved['git_forgejo_token'];
		}
		if ( empty( $saved['git_provider'] ) ) {
			$saved['git_provider'] = 'forgejo';
		}
		// Keep legacy mirror keys only until settings form migrates; drop only if new key is present.
		unset( $saved['git_forgejo_url'], $saved['git_forgejo_token'] );
		Legacy::update_option( self::OPTION, $saved );
	}

	/**
	 * Resolve legacy git_forgejo_* key aliases to canonical keys.
	 */
	private static function canonical_key( string $key ): string {
		if ( 'git_forgejo_url' === $key ) {
			return 'git_host_url';
		}
		if ( 'git_forgejo_token' === $key ) {
			return 'git_token';
		}
		return $key;
	}

	/**
	 * Get one setting; wp-config constants win for connection fields.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$key = self::canonical_key( $key );
		foreach ( self::constants_for( $key ) as $const ) {
			if ( defined( $const ) && '' !== (string) constant( $const ) ) {
				return (string) constant( $const );
			}
		}
		$all = self::raw();
		return $all[ $key ] ?? null;
	}

	/**
	 * Whether a field is locked by a wp-config constant.
	 *
	 * @param string $key Setting key.
	 */
	public static function is_locked( string $key ): bool {
		$key = self::canonical_key( $key );
		foreach ( self::constants_for( $key ) as $const ) {
			if ( defined( $const ) && '' !== (string) constant( $const ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Constant names that override a key (new name first, legacy alias after).
	 *
	 * @param string $key Canonical setting key.
	 * @return string[]
	 */
	private static function constants_for( string $key ): array {
		$map = array(
			'base_url'           => array( 'WPDOCS_BASE_URL' ),
			'token_id'           => array( 'WPDOCS_TOKEN_ID' ),
			'token_secret'       => array( 'WPDOCS_TOKEN_SECRET' ),
			'refresh_secret'     => array( 'WPDOCS_REFRESH_SECRET' ),
			'git_provider'       => array( 'WPDOCS_GIT_PROVIDER' ),
			'git_host_url'       => array( 'WPDOCS_GIT_HOST_URL', 'WPDOCS_GIT_FORGEJO_URL' ),
			'git_token'          => array( 'WPDOCS_GIT_TOKEN', 'WPDOCS_GIT_FORGEJO_TOKEN' ),
			'git_webhook_secret' => array( 'WPDOCS_GIT_WEBHOOK_SECRET' ),
		);
		return $map[ $key ] ?? array();
	}

	/** BookStack base URL without trailing slash. */
	public static function base_url(): string {
		return untrailingslashit( esc_url_raw( (string) self::get( 'base_url' ) ) );
	}

	/** Git provider: forgejo | github | gitlab. */
	public static function git_provider(): string {
		$p = (string) self::get( 'git_provider' );
		return in_array( $p, array( 'forgejo', 'github', 'gitlab' ), true ) ? $p : 'forgejo';
	}

	/** Comments BFF URL without trailing slash. */
	public static function bff_url(): string {
		return untrailingslashit( esc_url_raw( (string) self::get( 'bff_url' ) ) );
	}

	/**
	 * Unified comments only when content mode is CocoBook / 文档站.
	 */
	public static function comments_enabled(): bool {
		return self::CONTENT_COCOBOOK === self::content_mode() && (bool) self::get( 'comments' );
	}

	/** `id:secret` or empty string. */
	public static function token_pair(): string {
		$id     = trim( (string) self::get( 'token_id' ) );
		$secret = trim( (string) self::get( 'token_secret' ) );
		return ( '' === $id || '' === $secret ) ? '' : $id . ':' . $secret;
	}

	/** Whether the CocoBook connection is configured. */
	public static function is_configured(): bool {
		return '' !== self::base_url() && '' !== self::token_pair();
	}

	/** keep | cocobook | git */
	public static function content_mode(): string {
		$m = (string) self::get( 'content_mode' );
		return in_array( $m, array( self::CONTENT_KEEP, self::CONTENT_COCOBOOK, self::CONTENT_GIT ), true )
			? $m
			: self::CONTENT_COCOBOOK;
	}

	/**
	 * CocoBook rollout. Forced off when content_mode is not cocobook.
	 */
	public static function mode(): string {
		if ( self::CONTENT_COCOBOOK !== self::content_mode() ) {
			return self::MODE_OFF;
		}
		$m = (string) self::get( 'mode' );
		return in_array( $m, array( self::MODE_OFF, self::MODE_PILOT, self::MODE_ALL ), true ) ? $m : self::MODE_PILOT;
	}

	/**
	 * Selected book IDs.
	 *
	 * @return int[]
	 */
	public static function books(): array {
		return self::int_list( self::get( 'books' ) );
	}

	/**
	 * Pilot WP post IDs.
	 *
	 * @return int[]
	 */
	public static function pilot_post_ids(): array {
		return self::int_list( self::get( 'pilot_post_ids' ) );
	}

	/**
	 * Post types the plugin may take over.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$v = self::get( 'post_types' );
		$v = is_array( $v ) ? $v : array( 'post' );
		return array_values( array_filter( array_map( 'sanitize_key', $v ) ) );
	}

	/**
	 * Git general settings shape for GIW host.
	 *
	 * @return array<string,mixed>
	 */
	public static function git_general(): array {
		$host  = untrailingslashit( (string) self::get( 'git_host_url' ) );
		$token = (string) self::get( 'git_token' );
		return array(
			'webhook_secret'       => (string) self::get( 'git_webhook_secret' ),
			'provider'             => self::git_provider(),
			'host_url'             => $host,
			'access_token'         => $token,
			'forgejo_url'          => $host,
			'forgejo_access_token' => $token,
			'base_directory'       => (string) self::get( 'git_base_directory' ),
			'default_post_type'    => sanitize_key( (string) self::get( 'git_default_post_type' ) ) ?: 'post',
			'default_post_author'  => max( 1, (int) self::get( 'git_default_post_author' ) ),
			'sync_interval'        => sanitize_key( (string) self::get( 'git_sync_interval' ) ) ?: 'hourly',
			'target_blog_id'       => 0,
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function git_repositories(): array {
		$repos = self::get( 'git_repositories' );
		if ( ! is_array( $repos ) || empty( $repos ) ) {
			// One-shot adopt from standalone GIW if present.
			$legacy = get_option( 'giw_repositories', null );
			if ( is_array( $legacy ) && ! empty( $legacy ) ) {
				return $legacy;
			}
			return array();
		}
		return $repos;
	}

	/**
	 * @param array<int,array<string,mixed>> $repos Repos.
	 */
	public static function save_git_repositories( array $repos ): void {
		$cur = Legacy::get_option( self::OPTION, array() );
		$cur = is_array( $cur ) ? $cur : array();
		$cur['git_repositories'] = $repos;
		Legacy::update_option( self::OPTION, $cur );
	}

	/**
	 * Normalize a list of positive ints from array or comma/space string.
	 *
	 * @param mixed $v Input.
	 * @return int[]
	 */
	public static function int_list( $v ): array {
		if ( is_string( $v ) ) {
			$v = preg_split( '/[\s,，]+/u', $v );
		}
		if ( ! is_array( $v ) ) {
			return array();
		}
		$ids = array_filter( array_map( 'absint', $v ) );
		return array_values( array_unique( $ids ) );
	}

	/** Whether legacy-path redirects are on and connection is configured. */
	public static function redirects_enabled(): bool {
		return (bool) self::get( 'redirects' ) && self::is_configured();
	}

	/** Whether WPCY white-label & suite route inheritance toggle is enabled. */
	public static function suite_whitelabel_sync_enabled(): bool {
		return (bool) self::get( 'suite_whitelabel_sync' );
	}

	/** Whether WPMind AI docs summary/QA and llms.txt sync is enabled. */
	public static function wpmind_ai_docs_enabled(): bool {
		$v = self::get( 'wpmind_ai_docs_enabled' );
		return null === $v ? true : (bool) $v;
	}

}
