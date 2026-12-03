<?php
/**
 * Redirect and search/suggest REST endpoints trait for WPDocs Controller.
 *
 * @package Wpdocs
 */

declare(strict_types=1);

namespace Wpdocs\Rest;

use Wpdocs\Bind\Repository as BindRepo;
use Wpdocs\Bind\ResolveDraft;
use Wpdocs\Bind\Suggest;
use Wpdocs\Http\BookStackClient;
use Wpdocs\Metrics;
use Wpdocs\Publish\HttpSource;
use Wpdocs\Publish\Probe;
use Wpdocs\Redirect\Listener;
use Wpdocs\Redirect\Repository as RedirectRepo;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ControllerSearchTrait {

	public static function list_redirects( WP_REST_Request $req ): WP_REST_Response {
		$status = (string) ( $req->get_param( 'status' ) ?: '' );
		$page   = max( 1, (int) $req->get_param( 'page' ) );
		$per    = max( 1, min( 200, (int) ( $req->get_param( 'per_page' ) ?: 50 ) ) );
		return new WP_REST_Response(
			array(
				'total' => RedirectRepo::count( $status ),
				'items' => RedirectRepo::list( $status, $per, ( $page - 1 ) * $per ),
			)
		);
	}

	public static function upsert_redirect( WP_REST_Request $req ): WP_REST_Response {
		$id = RedirectRepo::upsert( self::request_payload( $req ) );
		return new WP_REST_Response( array( 'id' => $id ), $id ? 200 : 400 );
	}

	public static function dry_run( WP_REST_Request $req ): WP_REST_Response {
		$path = (string) $req->get_param( 'path' );
		return new WP_REST_Response( Listener::dry_run( $path ) );
	}

	/**
	 * GET /search?q=: BookStack search proxy (Token required).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search( WP_REST_Request $req ) {
		$q = trim( (string) $req->get_param( 'q' ) );
		if ( '' === $q ) {
			return new WP_Error( 'wpdocs_bad_search', 'q is required', array( 'status' => 400 ) );
		}
		$count = max( 1, min( 100, (int) ( $req->get_param( 'count' ) ?: 20 ) ) );
		$page  = max( 1, (int) ( $req->get_param( 'page' ) ?: 1 ) );
		$pack  = self::bookstack_search( $q, $count, $page );
		if ( is_wp_error( $pack ) ) {
			return $pack;
		}
		$items = array();
		foreach ( $pack['raw'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$n = Suggest::normalize_search_row( $row );
			if ( null !== $n ) {
				$items[] = $n;
			}
		}
		return new WP_REST_Response(
			array(
				'q'     => $q,
				'total' => (int) ( $pack['total'] ?? count( $items ) ),
				'items' => $items,
			)
		);
	}

	/**
	 * GET /suggest?q=: bind candidates from BookStack search (pages by default).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function suggest( WP_REST_Request $req ) {
		$q = trim( (string) $req->get_param( 'q' ) );
		if ( '' === $q ) {
			return new WP_Error( 'wpdocs_bad_suggest', 'q is required', array( 'status' => 400 ) );
		}
		$count = max( 1, min( 50, (int) ( $req->get_param( 'count' ) ?: 12 ) ) );
		$type  = sanitize_key( (string) ( $req->get_param( 'type' ) ?: 'page' ) );
		if ( 'all' === $type ) {
			$type = '';
		}
		$pack = self::bookstack_search( $q, $count, 1 );
		if ( is_wp_error( $pack ) ) {
			return $pack;
		}
		$items = Suggest::bind_candidates( $pack['raw'], $type );
		return new WP_REST_Response(
			array(
				'q'     => $q,
				'type'  => '' === $type ? 'all' : $type,
				'total' => count( $items ),
				'items' => $items,
			)
		);
	}

	/**
	 * Shared Token search. Never stores bodies in options.
	 *
	 * @return array{raw:array<int,mixed>,total:int}|WP_Error
	 */
	private static function bookstack_search( string $q, int $count, int $page ) {
		$client = BookStackClient::from_config(
			array(
				'base_url' => HttpSource::base_url(),
			)
		);
		if ( ! $client ) {
			return new WP_Error(
				'wpdocs_no_token',
				'WPDOCS_TOKEN_ID / WPDOCS_TOKEN_SECRET required',
				array( 'status' => 503 )
			);
		}
		$res = $client->search( $q, $count, $page );
		if ( empty( $res['ok'] ) ) {
			$status = 502;
			if ( BookStackClient::ERR_AUTH === ( $res['error'] ?? '' ) ) {
				$status = 401;
			} elseif ( BookStackClient::ERR_RATE === ( $res['error'] ?? '' ) ) {
				$status = 429;
			} elseif ( BookStackClient::ERR_CONFIG === ( $res['error'] ?? '' ) ) {
				$status = 400;
			}
			return new WP_Error(
				'wpdocs_search_failed',
				(string) ( $res['error'] ?? 'http' ),
				array(
					'status' => $status,
					'code'   => (int) ( $res['code'] ?? 0 ),
				)
			);
		}
		$data = isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array();
		$raw  = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
		return array(
			'raw'   => $raw,
			'total' => (int) ( $data['total'] ?? count( $raw ) ),
		);
	}
}
