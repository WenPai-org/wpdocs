<?php
/**
 * POST action handler trait for WPDocs admin menu.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Admin;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Bind\RemoteMeta;
use Wpdocs\Http\BookStackClient;
use Wpdocs\Publish\HttpSource;
use Wpdocs\Redirect\Repository as RedirectRepo;
use Wpdocs\Settings;
use Wpdocs\Client;
use Wpdocs\Catalog;
use Wpdocs\Core;
use Wpdocs\Compat\Legacy;
use Wpdocs\Git\Engine as GitEngine;
use Wpdocs\Import\CocoBook as CocoBookImport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait MenuPostHandlerTrait {

	public static function handle_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Explicit manual probe refresh (non-JS fallback; JS uses async REST /wpdocs/v1/status?refresh=1).
		if ( isset( $_POST['wpdocs_probe_refresh_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_probe_refresh_nonce'] ) ), 'wpdocs_probe_refresh' ) ) {
			HttpSource::status( true );
			wp_safe_redirect( self::url( 'overview' ) );
			exit;
		}

		// Full settings (connection / books / rollout / comments).
		if ( isset( $_POST['wpdocs_settings_full_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_settings_full_nonce'] ) ), 'wpdocs_settings_full' ) ) {
			$input = array();
			foreach ( array( 'wpdocs_settings', 'wpdocs' ) as $key ) {
				if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
					$input = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					break;
				}
			}
			Settings::save( is_array( $input ) ? $input : array() );
			\Wpdocs\Publish\HttpSource::bust_status_cache();
			Client::mark_stale( 'admin-books' );
			$mode = isset( $_POST['wpdocs_mode'] ) && 'advanced' === sanitize_key( (string) wp_unslash( $_POST['wpdocs_mode'] ) ) ? '&mode=advanced' : '';
			wp_safe_redirect( self::url( 'settings', '', 'updated=1' . $mode ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_test_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_test_nonce'] ) ), 'wpdocs_test' ) ) {
			Client::$force = true;
			$res = Client::get( 'system' );
			$ok  = ! is_wp_error( $res );
			wp_safe_redirect( self::url( 'tools', 'sync', 'msg=' . ( $ok ? 'test_ok' : 'test_error' ) ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_sync_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_sync_nonce'] ) ), 'wpdocs_sync' ) ) {
			$cat = Core::sync_now();
			$ok  = ! is_wp_error( $cat );
			wp_safe_redirect( self::url( 'tools', 'sync', 'msg=' . ( $ok ? 'synced' : 'sync_error' ) ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_import_cb_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_import_cb_nonce'] ) ), 'wpdocs_import_cb' ) ) {
			if ( empty( $_POST['wpdocs_import_confirm'] ) ) {
				wp_safe_redirect( self::url( 'tools', 'sync', 'msg=import_error' ) );
				exit;
			}
			$stats = CocoBookImport::run();
			$ok    = $stats['fail'] < 1 && $stats['ok'] > 0;
			Legacy::update_option(
				'wpdocs_log',
				array_merge(
					(array) Legacy::get_option( 'wpdocs_log', array() ),
					array(
						array(
							't' => time(),
							'l' => 'import',
							'm' => sprintf( 'CocoBook import ok=%d fail=%d skip=%d', $stats['ok'], $stats['fail'], $stats['skipped'] ),
						),
					)
				)
			);
			wp_safe_redirect( self::url( 'tools', 'sync', 'msg=' . ( $ok ? 'imported' : ( $stats['ok'] > 0 ? 'imported_partial' : 'import_error' ) ) ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_git_pull_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_git_pull_nonce'] ) ), 'wpdocs_git_pull' ) ) {
			$force   = ! empty( $_POST['wpdocs_git_force'] );
			$repo_id = isset( $_POST['wpdocs_git_repo_id'] ) ? (int) $_POST['wpdocs_git_repo_id'] : 0;
			if ( $repo_id > 0 ) {
				$res = GitEngine::pull_repo( $repo_id, $force );
				$ok  = ! is_wp_error( $res );
			} else {
				$all = GitEngine::pull_all( $force );
				$ok  = true;
				foreach ( $all as $one ) {
					if ( is_wp_error( $one ) ) {
						$ok = false;
						break;
					}
				}
				if ( empty( $all ) ) {
					$ok = false;
				}
			}
			wp_safe_redirect( self::url( 'tools', 'sync', 'msg=' . ( $ok ? 'git_ok' : 'git_error' ) ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_git_sync_local_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_git_sync_local_nonce'] ) ), 'wpdocs_git_sync_local' ) ) {
			$res = GitEngine::sync_local( ! empty( $_POST['wpdocs_git_force'] ) );
			$ok  = ! is_wp_error( $res );
			wp_safe_redirect( self::url( 'tools', 'sync', 'msg=' . ( $ok ? 'git_local' : 'git_error' ) ) );
			exit;
		}

		if ( isset( $_POST['wpdocs_bind_row_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_bind_row_nonce'] ) ), 'wpdocs_bind_row' ) ) {
			$row_id = (int) ( $_POST['wpdocs_bind_row_id'] ?? 0 );
			$action = sanitize_key( (string) ( $_POST['wpdocs_bind_row_action'] ?? '' ) );
			$ok     = false;
			if ( 'delete' === $action ) {
				$ok = BindRepo::delete( $row_id );
			} elseif ( 'disable' === $action ) {
				$ok = BindRepo::set_status( $row_id, 'disabled' );
			} elseif ( 'enable' === $action ) {
				$ok = BindRepo::set_status( $row_id, 'active' );
			}
			$q    = $ok ? 'updated=1' : 'error=1';
			$mode = isset( $_POST['wpdocs_mode'] ) && 'advanced' === sanitize_key( (string) wp_unslash( $_POST['wpdocs_mode'] ) ) ? '&mode=advanced' : '';
			wp_safe_redirect( self::url( 'tools', 'bindings', $q . $mode ) );
			exit;
		}

		if ( isset( $_POST['wpdocs_redir_row_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_redir_row_nonce'] ) ), 'wpdocs_redir_row' ) ) {
			$row_id = (int) ( $_POST['wpdocs_redir_row_id'] ?? 0 );
			$action = sanitize_key( (string) ( $_POST['wpdocs_redir_row_action'] ?? '' ) );
			$ok     = false;
			if ( 'delete' === $action ) {
				$ok = RedirectRepo::delete( $row_id );
			} elseif ( in_array( $action, RedirectRepo::statuses(), true ) ) {
				$row = RedirectRepo::find_by_id( $row_id );
				if ( $row ) {
					$ok = (bool) RedirectRepo::upsert(
						array(
							'wp_path'  => (string) $row->wp_path,
							'page_id'  => (int) $row->page_id,
							'status'   => $action,
							'source'   => (string) ( $row->source ?? 'manual' ),
							'wp_title' => (string) ( $row->wp_title ?? '' ),
						)
					);
				}
			}
			$q    = $ok ? 'updated=1' : 'error=1';
			$mode = isset( $_POST['wpdocs_mode'] ) && 'advanced' === sanitize_key( (string) wp_unslash( $_POST['wpdocs_mode'] ) ) ? '&mode=advanced' : '';
			$filt = sanitize_key( (string) ( $_POST['wpdocs_redir_filter'] ?? '' ) );
			if ( $filt && in_array( $filt, RedirectRepo::statuses(), true ) ) {
				$q .= '&status=' . rawurlencode( $filt );
			}
			wp_safe_redirect( self::url( 'tools', 'redirects', $q . $mode ) );
			exit;
		}

		if ( isset( $_POST['wpdocs_bind_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_bind_nonce'] ) ), 'wpdocs_bind' ) ) {
			$source = sanitize_key( (string) ( $_POST['source'] ?? 'manual' ) );
			$status = sanitize_key( (string) ( $_POST['status'] ?? 'active' ) );
			if ( ! in_array( $source, array( 'manual', 'slug', 'import' ), true ) ) {
				$source = 'manual';
			}
			if ( ! in_array( $status, array( 'active', 'disabled' ), true ) ) {
				$status = 'active';
			}
			$page_id = (int) ( $_POST['docs_page_id'] ?? 0 );
			$mode    = isset( $_POST['wpdocs_mode'] ) && 'advanced' === sanitize_key( (string) wp_unslash( $_POST['wpdocs_mode'] ) ) ? '&mode=advanced' : '';
			// When Token is configured and page id is set, refuse dirty rows (page missing / auth fail).
			if ( $page_id > 0 ) {
				$client = BookStackClient::from_config(
					array(
						'base_url' => HttpSource::base_url(),
					)
				);
				if ( $client ) {
					$probe = $client->page( $page_id );
					if ( empty( $probe['ok'] ) ) {
						wp_safe_redirect( self::url( 'tools', 'bindings', 'error=1' . $mode ) );
						exit;
					}
					$data = isset( $probe['data'] ) && is_array( $probe['data'] ) ? $probe['data'] : array();
					if ( empty( $_POST['docs_book_slug'] ) && ! empty( $data['book_slug'] ) ) {
						$_POST['docs_book_slug'] = (string) $data['book_slug'];
					}
					if ( empty( $_POST['docs_page_slug'] ) && ! empty( $data['slug'] ) ) {
						$_POST['docs_page_slug'] = (string) $data['slug'];
					}
				}
			}
			$id = BindRepo::upsert(
				array(
					'wp_post_id'     => (int) ( $_POST['wp_post_id'] ?? 0 ),
					'wp_post_type'   => sanitize_key( (string) ( $_POST['wp_post_type'] ?? 'post' ) ),
					'docs_page_id'   => $page_id,
					'docs_book_slug' => sanitize_title( (string) ( $_POST['docs_book_slug'] ?? '' ) ),
					'docs_page_slug' => sanitize_title( (string) ( $_POST['docs_page_slug'] ?? '' ) ),
					'external_id'    => sanitize_text_field( (string) ( $_POST['external_id'] ?? '' ) ),
					'source'         => $source,
					'status'         => $status,
				)
			);
			if ( $id && $page_id > 0 ) {
				RemoteMeta::bust( $page_id );
			}
			$q = $id ? 'updated=1' : 'error=1';
			wp_safe_redirect( self::url( 'tools', 'bindings', $q . $mode ) );
			exit;
		}
		if ( isset( $_POST['wpdocs_redir_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpdocs_redir_nonce'] ) ), 'wpdocs_redir' ) ) {
			$page_id = (int) ( $_POST['docs_page_id'] ?? $_POST['page_id'] ?? 0 );
			$id      = RedirectRepo::upsert(
				array(
					'wp_path'  => (string) ( $_POST['wp_path'] ?? '' ),
					'page_id'  => $page_id,
					'status'   => sanitize_key( (string) ( $_POST['status'] ?? 'matched' ) ),
					'source'   => 'manual',
					'wp_title' => sanitize_text_field( (string) ( $_POST['wp_title'] ?? '' ) ),
				)
			);
			$q    = $id ? 'updated=1' : 'error=1';
			$mode = View::is_advanced() ? '&mode=advanced' : '';
			// Prefer posted mode so save keeps advanced fields visible.
			if ( isset( $_POST['wpdocs_mode'] ) && 'advanced' === sanitize_key( (string) wp_unslash( $_POST['wpdocs_mode'] ) ) ) {
				$mode = '&mode=advanced';
			}
			wp_safe_redirect( self::url( 'tools', 'redirects', $q . $mode ) );
			exit;
		}
	}
}
