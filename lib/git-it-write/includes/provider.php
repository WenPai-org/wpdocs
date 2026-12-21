<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Git hosting provider abstraction (Forgejo/Gitea, GitHub, GitLab).
 *
 * Reads Git_It_Write::general_settings() keys: provider, host_url, access_token.
 */
class GIW_Provider {

	/** @return string forgejo | github | gitlab */
	public static function kind() {
		$s = Git_It_Write::general_settings();
		$p = isset( $s['provider'] ) ? sanitize_key( (string) $s['provider'] ) : 'forgejo';
		return in_array( $p, array( 'forgejo', 'github', 'gitlab' ), true ) ? $p : 'forgejo';
	}

	public static function host() {
		$s    = Git_It_Write::general_settings();
		$host = isset( $s['host_url'] ) && '' !== (string) $s['host_url']
			? (string) $s['host_url']
			: ( isset( $s['forgejo_url'] ) ? (string) $s['forgejo_url'] : '' );
		if ( '' === $host ) {
			if ( 'github' === self::kind() ) {
				return 'https://github.com';
			}
			if ( 'gitlab' === self::kind() ) {
				return 'https://gitlab.com';
			}
		}
		return untrailingslashit( $host );
	}

	public static function token() {
		$s = Git_It_Write::general_settings();
		if ( isset( $s['access_token'] ) && '' !== (string) $s['access_token'] ) {
			return (string) $s['access_token'];
		}
		return isset( $s['forgejo_access_token'] ) ? (string) $s['forgejo_access_token'] : '';
	}

	/** Repo path as the provider knows it; $user may itself contain '/' (GitLab subgroups). */
	public static function repo_path( $user, $repo ) {
		return trim( (string) $user, '/' ) . '/' . trim( (string) $repo, '/' );
	}

	/** API base URL for tree/file metadata. */
	public static function api_base() {
		$host = self::host();
		$kind = self::kind();
		if ( 'github' === $kind ) {
			$h = strtolower( (string) wp_parse_url( $host, PHP_URL_HOST ) );
			if ( '' === $h || 'github.com' === $h || 'www.github.com' === $h ) {
				return 'https://api.github.com';
			}
			return $host . '/api/v3';
		}
		if ( 'gitlab' === $kind ) {
			return $host . '/api/v4';
		}
		return $host . '/api/v1';
	}

	/** Request headers for authenticated API calls (omits auth header when token is empty). */
	public static function auth_headers() {
		$token = trim( self::token() );
		$kind  = self::kind();
		if ( '' === $token ) {
			return 'github' === $kind ? array( 'Accept' => 'application/vnd.github+json' ) : array();
		}
		if ( 'gitlab' === $kind ) {
			return array( 'PRIVATE-TOKEN' => $token );
		}
		if ( 'github' === $kind ) {
			return array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/vnd.github+json',
			);
		}
		return array( 'Authorization' => 'token ' . $token );
	}

	/**
	 * Fetch the recursive file tree, normalized to [{path, sha, type}].
	 *
	 * @return array|false false on failure.
	 */
	public static function fetch_tree( $user, $repo, $branch ) {
		if ( 'gitlab' === self::kind() ) {
			return self::fetch_tree_gitlab( $user, $repo, $branch );
		}
		$url = self::tree_url( $user, $repo, $branch );
		$res = self::api_get( $url );
		if ( ! $res || ! isset( $res->tree ) || ! is_array( $res->tree ) ) {
			return false;
		}
		return $res->tree;
	}

	/** Recursive tree endpoint URL for the active provider. */
	public static function tree_url( $user, $repo, $branch ) {
		$path = self::repo_path( $user, $repo );
		if ( 'gitlab' === self::kind() ) {
			return self::api_base() . '/projects/' . rawurlencode( $path ) . '/repository/tree?ref=' . rawurlencode( (string) $branch ) . '&recursive=true&per_page=100&page=1';
		}
		return self::api_base() . '/repos/' . $path . '/git/trees/' . rawurlencode( (string) $branch ) . '?recursive=1';
	}

	/** GitLab tree endpoint (paginated, flat array response). */
	private static function fetch_tree_gitlab( $user, $repo, $branch ) {
		$project = rawurlencode( self::repo_path( $user, $repo ) );
		$ref     = rawurlencode( (string) $branch );
		$items   = array();
		$page    = 1;
		do {
			$url = self::api_base() . '/projects/' . $project . '/repository/tree?ref=' . $ref . '&recursive=true&per_page=100&page=' . $page;
			$res = self::api_get( $url );
			if ( ! is_array( $res ) ) {
				return 1 === $page ? false : $items;
			}
			foreach ( $res as $item ) {
				if ( is_object( $item ) && isset( $item->path ) ) {
					if ( ! isset( $item->sha ) && isset( $item->id ) ) {
						$item->sha = $item->id;
					}
					$items[] = $item;
				}
			}
			++$page;
			if ( $page > 50 ) {
				break;
			}
		} while ( count( $res ) === 100 );
		return $items;
	}

	/** Authenticated GET returning decoded JSON (object|array) or false. */
	private static function api_get( $url ) {
		$headers = self::auth_headers();
		if ( ! isset( $headers['Accept'] ) ) {
			$headers['Accept'] = 'application/json';
		}
		$response = wp_remote_get( $url, array( 'headers' => $headers ) );
		if ( is_wp_error( $response ) ) {
			GIW_Utils::log( 'Provider API error: ' . $response->get_error_message() );
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			GIW_Utils::log( 'Provider API HTTP ' . $code . ' [' . $url . ']' );
			return false;
		}
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body );
		if ( null === $data && '' !== trim( (string) $body ) && 'null' !== trim( (string) $body ) ) {
			return false;
		}
		return $data;
	}

	/** Raw file content URL (used for markdown bodies and image sideload). */
	public static function raw_url( $user, $repo, $branch, $file_path ) {
		$host = self::host();
		$path = self::repo_path( $user, $repo );
		$kind = self::kind();
		$file = ltrim( (string) $file_path, '/' );
		if ( 'gitlab' === $kind ) {
			return $host . '/' . $path . '/-/raw/' . $branch . '/' . $file;
		}
		if ( 'github' === $kind ) {
			$h = strtolower( (string) wp_parse_url( $host, PHP_URL_HOST ) );
			if ( '' === $h || 'github.com' === $h || 'www.github.com' === $h ) {
				return 'https://raw.githubusercontent.com/' . $path . '/' . $branch . '/' . $file;
			}
			return $host . '/' . $path . '/raw/' . $branch . '/' . $file;
		}
		return $host . '/' . $path . '/raw/branch/' . $branch . '/' . $file;
	}

	/** Human-facing file URL (edit link / post meta). */
	public static function web_url( $user, $repo, $branch, $file_path ) {
		$host = self::host();
		$path = self::repo_path( $user, $repo );
		$kind = self::kind();
		$file = ltrim( (string) $file_path, '/' );
		if ( 'gitlab' === $kind ) {
			return $host . '/' . $path . '/-/blob/' . $branch . '/' . $file;
		}
		if ( 'github' === $kind ) {
			return $host . '/' . $path . '/blob/' . $branch . '/' . $file;
		}
		return $host . '/' . $path . '/src/branch/' . $branch . '/' . $file;
	}

	/**
	 * Extract the repo full name from a webhook payload.
	 *
	 * @param array $json Decoded webhook body.
	 * @return string e.g. "owner/repo" or "group/sub/repo".
	 */
	public static function webhook_repo_name( $json ) {
		if ( isset( $json['project']['path_with_namespace'] ) ) {
			return (string) $json['project']['path_with_namespace'];
		}
		if ( isset( $json['repository']['full_name'] ) ) {
			return (string) $json['repository']['full_name'];
		}
		return '';
	}
}
