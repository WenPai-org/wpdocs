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
final class Settings {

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
		);
	}

	/**
	 * All settings merged with defaults (constants not applied).
	 *
	 * @return array<string,mixed>
	 */
	public static function raw(): array {
		$saved = Legacy::get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		return self::migrate_git_keys( self::migrate_content_mode( $all ) );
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
	 * Sanitize and save from the settings form.
	 *
	 * @param array<string,mixed> $input Raw POST data.
	 * @return array<string,mixed> Saved settings.
	 */
	public static function save( array $input ): array {
		$saved_raw = Legacy::get_option( self::OPTION, array() );
		$saved_raw = is_array( $saved_raw ) ? $saved_raw : array();
		$cur       = self::raw();
		$out       = $cur;

		if ( isset( $input['base_url'] ) && ! self::is_locked( 'base_url' ) ) {
			$out['base_url'] = untrailingslashit( esc_url_raw( trim( (string) $input['base_url'] ) ) );
		}
		if ( array_key_exists( 'tree_url', $input ) ) {
			$out['tree_url'] = esc_url_raw( trim( (string) $input['tree_url'] ) );
		}
		if ( isset( $input['token_id'] ) && ! self::is_locked( 'token_id' ) ) {
			$out['token_id'] = sanitize_text_field( (string) $input['token_id'] );
		}
		// Secret is write-only: empty input keeps the stored value.
		if ( ! self::is_locked( 'token_secret' ) ) {
			if ( isset( $input['token_secret'] ) && '' !== trim( (string) $input['token_secret'] ) ) {
				$out['token_secret'] = sanitize_text_field( (string) $input['token_secret'] );
			}
			if ( ! empty( $input['token_secret_clear'] ) || self::kit_cleared( $input, 'token_secret' ) ) {
				$out['token_secret'] = '';
			}
		}
		if ( isset( $input['site_tag'] ) ) {
			$out['site_tag'] = sanitize_key( (string) $input['site_tag'] );
		}
		if ( isset( $input['content_mode'] ) ) {
			$cm                  = sanitize_key( (string) $input['content_mode'] );
			$out['content_mode'] = in_array( $cm, array( self::CONTENT_KEEP, self::CONTENT_COCOBOOK, self::CONTENT_GIT ), true )
				? $cm
				: self::CONTENT_COCOBOOK;
		}
		// Only rewrite books when CocoBook path is active (hidden panels still post empty).
		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) && array_key_exists( 'books', $input ) ) {
			$out['books'] = self::int_list( $input['books'] );
		}

		// Comments BFF is CocoBook-only; don't wipe when saving keep/git forms.
		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) ) {
			if ( array_key_exists( 'comments', $input ) || isset( $input['bff_url'] ) ) {
				$out['comments'] = isset( $input['comments'] ) && '1' === (string) $input['comments'];
			}
			if ( isset( $input['bff_url'] ) ) {
				$out['bff_url'] = untrailingslashit( esc_url_raw( trim( (string) $input['bff_url'] ) ) );
			}
		}

		// Rollout scope only applies to 文档站读取; ignore posted mode from hidden panels.
		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) && isset( $input['mode'] ) ) {
			$m           = sanitize_key( (string) $input['mode'] );
			$out['mode'] = in_array( $m, array( self::MODE_OFF, self::MODE_PILOT, self::MODE_ALL ), true ) ? $m : self::MODE_PILOT;
		}
		if ( self::CONTENT_KEEP === ( $out['content_mode'] ?? '' ) ) {
			$out['mode'] = self::MODE_OFF;
		}

		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) && isset( $input['pilot_post_ids'] ) ) {
			$out['pilot_post_ids'] = self::int_list( $input['pilot_post_ids'] );
		}
		if ( isset( $input['post_types'] ) ) {
			$types             = is_array( $input['post_types'] ) ? $input['post_types'] : explode( ',', (string) $input['post_types'] );
			$out['post_types'] = array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', $types ) ) ) );
		}
		if ( isset( $input['new_page_prefix'] ) ) {
			$p                      = '/' . trim( sanitize_text_field( (string) $input['new_page_prefix'] ), '/' ) . '/';
			$out['new_page_prefix'] = '//' === $p ? '/' : $p;
		}
		if ( isset( $input['page_ttl'] ) ) {
			$ttl             = (int) $input['page_ttl'];
			$out['page_ttl'] = $ttl <= 0 ? 0 : max( 60, min( DAY_IN_SECONDS, $ttl ) );
		}
		$out['redirects'] = isset( $input['redirects'] ) && '1' === (string) $input['redirects'];
		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) && isset( $input['comment_min_chars'] ) ) {
			$out['comment_min_chars'] = max( 1, min( 1000, (int) $input['comment_min_chars'] ) );
		}

		// Git fields (accept both new git_host_url/git_token and legacy git_forgejo_* form fields).
		$posted_git_url   = $input['git_host_url'] ?? $input['git_forgejo_url'] ?? null;
		$posted_git_token = $input['git_token'] ?? $input['git_forgejo_token'] ?? null;
		if ( isset( $input['git_provider'] ) && ! self::is_locked( 'git_provider' ) ) {
			$p = sanitize_key( (string) $input['git_provider'] );
			if ( in_array( $p, array( 'forgejo', 'github', 'gitlab' ), true ) ) {
				$out['git_provider'] = $p;
			}
		}
		if ( null !== $posted_git_url && ! self::is_locked( 'git_host_url' ) ) {
			$out['git_host_url'] = untrailingslashit( esc_url_raw( trim( (string) $posted_git_url ) ) );
		}
		if ( ! self::is_locked( 'git_token' ) ) {
			if ( null !== $posted_git_token && '' !== trim( (string) $posted_git_token ) ) {
				$out['git_token'] = sanitize_text_field( (string) $posted_git_token );
			}
			if (
				! empty( $input['git_token_clear'] )
				|| ! empty( $input['git_forgejo_token_clear'] )
				|| self::kit_cleared( $input, 'git_token' )
				|| self::kit_cleared( $input, 'git_forgejo_token' )
			) {
				$out['git_token'] = '';
			}
		}
		if ( isset( $input['git_webhook_secret'] ) && ! self::is_locked( 'git_webhook_secret' ) ) {
			$secret = trim( (string) $input['git_webhook_secret'] );
			if ( '' !== $secret ) {
				$out['git_webhook_secret'] = sanitize_text_field( $secret );
			}
		}
		if ( isset( $input['git_base_directory'] ) ) {
			$out['git_base_directory'] = sanitize_text_field( (string) $input['git_base_directory'] );
		}
		if ( isset( $input['git_default_post_type'] ) ) {
			$out['git_default_post_type'] = sanitize_key( (string) $input['git_default_post_type'] ) ?: 'post';
		}
		if ( isset( $input['git_default_post_author'] ) ) {
			$out['git_default_post_author'] = max( 1, (int) $input['git_default_post_author'] );
		}
		if ( isset( $input['git_sync_interval'] ) ) {
			$iv                       = sanitize_key( (string) $input['git_sync_interval'] );
			$out['git_sync_interval'] = in_array( $iv, array( 'every_30_minutes', 'hourly', 'every_6_hours', 'every_12_hours', 'daily' ), true )
				? $iv
				: 'hourly';
		}
		if ( isset( $input['git_repositories'] ) && is_array( $input['git_repositories'] ) ) {
			$out['git_repositories'] = self::sanitize_git_repos( $input['git_repositories'] );
		} elseif ( self::CONTENT_GIT === ( $out['content_mode'] ?? '' ) && array_key_exists( 'git_repo_slug', $input ) ) {
			// Simple settings form: update primary repo [1] while preserving secondary repos [2..N].
			$slug   = trim( (string) $input['git_repo_slug'], " \t\n\r\0\x0B/" );
			$folder = sanitize_text_field( (string) ( $input['git_repo_folder'] ?? '' ) );
			$branch = sanitize_text_field( (string) ( $input['git_repo_branch'] ?? 'main' ) ) ?: 'main';
			$user   = '';
			$repo   = '';
			if ( '' !== $slug && false !== strpos( $slug, '/' ) ) {
				$pos  = (int) strrpos( $slug, '/' );
				$user = sanitize_text_field( substr( $slug, 0, $pos ) );
				$repo = sanitize_text_field( substr( $slug, $pos + 1 ) );
			}
			$existing = is_array( $out['git_repositories'] ?? null ) ? $out['git_repositories'] : array();
			if ( '' === $user || '' === $repo ) {
				unset( $existing[1] );
			} else {
				$prev_1        = isset( $existing[1] ) && is_array( $existing[1] ) ? $existing[1] : array();
				$existing[1]   = array(
					'username'         => $user,
					'repository'       => $repo,
					'folder'           => $folder,
					'branch'           => $branch,
					'post_type'        => sanitize_key( (string) ( $input['git_repo_post_type'] ?? $prev_1['post_type'] ?? $out['git_default_post_type'] ?? 'post' ) ) ?: 'post',
					'post_author'      => max( 1, (int) ( $input['git_repo_post_author'] ?? $prev_1['post_author'] ?? $out['git_default_post_author'] ?? 1 ) ),
					'content_template' => (string) ( $prev_1['content_template'] ?? '%%content%%' ),
					'last_publish'     => (int) ( $input['git_repo_last_publish'] ?? $prev_1['last_publish'] ?? 0 ),
				);
			}
			ksort( $existing );
			$out['git_repositories'] = $existing;
		}
		// CocoBook rollout: UI only offers pilot|all; coerce off → pilot when in cocobook.
		if ( self::CONTENT_COCOBOOK === ( $out['content_mode'] ?? '' ) && self::MODE_OFF === ( $out['mode'] ?? '' ) ) {
			$out['mode'] = self::MODE_PILOT;
		}

		if ( isset( $input['refresh_secret'] ) && ! self::is_locked( 'refresh_secret' ) ) {
			$rs = trim( (string) $input['refresh_secret'] );
			if ( '' !== $rs ) {
				$out['refresh_secret'] = sanitize_text_field( $rs );
			}
		}
		if ( '' === (string) $out['refresh_secret'] ) {
			$out['refresh_secret'] = wp_generate_password( 40, false, false );
		}
		if ( self::CONTENT_GIT === ( $out['content_mode'] ?? '' ) && '' === (string) ( $out['git_webhook_secret'] ?? '' ) ) {
			$out['git_webhook_secret'] = wp_generate_password( 32, false, false );
		}

		// Adopt standalone GIW general settings once when switching to git with empty host url.
		if ( self::CONTENT_GIT === ( $out['content_mode'] ?? '' ) && '' === (string) ( $out['git_host_url'] ?? '' ) ) {
			$giw = get_option( 'giw_general_settings', array() );
			if ( is_array( $giw ) && ! empty( $giw['forgejo_url'] ) ) {
				$out['git_host_url']       = untrailingslashit( (string) $giw['forgejo_url'] );
				$out['git_token']          = (string) ( $giw['forgejo_access_token'] ?? $out['git_token'] );
				$out['git_webhook_secret'] = (string) ( $giw['webhook_secret'] ?? $out['git_webhook_secret'] );
				$out['git_base_directory'] = (string) ( $giw['base_directory'] ?? $out['git_base_directory'] );
			}
		}

		// Persist only keys that were saved before, posted now, or generated
		// secrets — never inject pure defaults into the option.
		unset( $saved_raw['git_forgejo_url'], $saved_raw['git_forgejo_token'] );
		$generated = array( 'refresh_secret', 'git_webhook_secret' );
		$persist   = array();
		foreach ( $out as $k => $v ) {
			$posted_repo = 'git_repositories' === $k && array_key_exists( 'git_repo_slug', $input );
			$posted_git  = ( 'git_host_url' === $k && ( array_key_exists( 'git_forgejo_url', $input ) || '' !== (string) $v ) )
				|| ( 'git_token' === $k && ( array_key_exists( 'git_forgejo_token', $input ) || '' !== (string) $v ) );
			if ( array_key_exists( $k, $saved_raw ) || array_key_exists( $k, $input ) || $posted_repo || $posted_git || in_array( $k, $generated, true ) ) {
				$persist[ $k ] = $v;
			}
		}
		if ( isset( $persist['tree_url'] ) && '' === trim( (string) $persist['tree_url'] ) ) {
			unset( $persist['tree_url'] );
		}

		Legacy::update_option( self::OPTION, $persist );
		return $out;
	}

	/**
	 * @param array<int|string,mixed> $raw Raw repo rows from form.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sanitize_git_repos( array $raw ): array {
		$out = array();
		$i   = 0;
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$user = sanitize_text_field( (string) ( $row['username'] ?? '' ) );
			$repo = sanitize_text_field( (string) ( $row['repository'] ?? '' ) );
			if ( '' === $user && '' === $repo ) {
				continue;
			}
			++$i;
			$out[ $i ] = array(
				'username'         => $user,
				'repository'       => $repo,
				'folder'           => sanitize_text_field( (string) ( $row['folder'] ?? '' ) ),
				'branch'           => sanitize_text_field( (string) ( $row['branch'] ?? 'main' ) ) ?: 'main',
				'post_type'        => sanitize_key( (string) ( $row['post_type'] ?? 'post' ) ) ?: 'post',
				'post_author'      => max( 1, (int) ( $row['post_author'] ?? 1 ) ),
				'content_template' => (string) ( $row['content_template'] ?? '%%content%%' ),
				'last_publish'     => (int) ( $row['last_publish'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Kit secret "clear" marker: {option}[__wenpai_clear][] lists field ids.
	 *
	 * @param array<string,mixed> $input Raw POST data.
	 * @param string              $id    Field id.
	 */
	private static function kit_cleared( array $input, string $id ): bool {
		$list = $input['__wenpai_clear'] ?? array();
		return is_array( $list ) && in_array( $id, array_map( 'strval', $list ), true );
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

}
