<?php
/**
 * Settings sanitization and persistence trait.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs;

use Wpdocs\Compat\Legacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait SettingsSaveTrait {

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
			$cm = sanitize_key( (string) $input['content_mode'] );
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
		$gated_toggles     = array(
			'suite_whitelabel_sync'  => 'wp-china-yes',
			'wpmind_ai_docs_enabled' => 'wpmind',
		);
		foreach ( $gated_toggles as $gate_field => $req_slug ) {
			if ( ! array_key_exists( $gate_field, $input ) ) {
				continue;
			}
			$req_active = class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'is_required_plugin_active' )
				? \Wenpai_Admin_UI::is_required_plugin_active( $req_slug )
				: false;
			if ( $req_active ) {
				$out[ $gate_field ] = '1' === (string) $input[ $gate_field ] || true === $input[ $gate_field ];
			} else {
				// Server-side S2 gate guard: preserve stored value when required hub plugin is inactive.
				$out[ $gate_field ] = array_key_exists( $gate_field, $saved_raw ) ? (bool) $saved_raw[ $gate_field ] : (bool) $cur[ $gate_field ];
			}
		}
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
		if ( ! self::is_locked( 'git_webhook_secret' ) ) {
			if ( isset( $input['git_webhook_secret'] ) && '' !== trim( (string) $input['git_webhook_secret'] ) ) {
				$out['git_webhook_secret'] = sanitize_text_field( trim( (string) $input['git_webhook_secret'] ) );
			}
			if ( ! empty( $input['git_webhook_secret_clear'] ) || self::kit_cleared( $input, 'git_webhook_secret' ) ) {
				$out['git_webhook_secret'] = '';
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
				$prev_1      = isset( $existing[1] ) && is_array( $existing[1] ) ? $existing[1] : array();
				$existing[1] = array(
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
		// CocoBook rollout: UI only offers pilot|all; coerce off -> pilot when in cocobook.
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
		// secrets: never inject pure defaults into the option. Absent keys keep
		// "unset" semantics downstream (e.g. tree_url -> default /books probe).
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
		// tree_url UI contract: empty means "use default /books" → drop the key
		// (also cleans up '' persisted by older saves).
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
}
