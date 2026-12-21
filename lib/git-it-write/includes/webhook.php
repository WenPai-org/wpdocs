<?php

if( ! defined( 'ABSPATH' ) ) exit;

class GIW_Webhook{

    private static $initialized = false;

    public static function init(){
        if ( self::$initialized ) {
            return;
        }
        self::$initialized = true;

        add_action( 'rest_api_init', function () {
            register_rest_route( 'giw/v1', '/publish', array(
                'methods' => 'POST',
                'callback' => array( __CLASS__, 'handle_webhook'),
                'permission_callback' => array( __CLASS__, 'check_permission' )
            ));
        });

    }

    /**
     * Detect which git host sent this webhook and verify its signature/token.
     *
     * @return string|WP_Error 'github'|'gitlab'|'forgejo'|'pong' or WP_Error.
     */
    public static function verify_request( WP_REST_Request $req ){

        $settings = Git_It_Write::general_settings();
        $secret   = trim( isset( $settings['webhook_secret'] ) ? (string) $settings['webhook_secret'] : '' );

        if( empty( $secret ) ){
            return self::error( 'no_server_secret', 'No secret configured on server', array( 'status' => 500 ) );
        }

        $body = $req->get_body();

        // GitHub: X-GitHub-Event + X-Hub-Signature-256 (HMAC-SHA256, "sha256=<hex>")
        $gh_event = $req->get_header( 'X-GitHub-Event' );
        if( $gh_event ){
            if( !in_array( $gh_event, array( 'push', 'ping' ), true ) ){
                return self::error( 'unsupported_event', 'Unsupported GitHub event: ' . $gh_event, array( 'status' => 400 ) );
            }
            $sig = (string) $req->get_header( 'X-Hub-Signature-256' );
            if( !preg_match( '/^sha256=([a-f0-9]{64})$/i', $sig, $m )
                || !hash_equals( hash_hmac( 'sha256', $body, $secret ), strtolower( $m[1] ) ) ){
                return self::error( 'signature_mismatch', 'GitHub signature mismatch', array( 'status' => 400 ) );
            }
            if( 'ping' === $gh_event ){
                return 'pong';
            }
            GIW_Utils::log( 'GitHub webhook event: ' . $gh_event );
            return 'github';
        }

        // GitLab: X-Gitlab-Event + X-Gitlab-Token (plaintext secret compare)
        $gl_event = $req->get_header( 'X-Gitlab-Event' );
        if( $gl_event ){
            if( false === stripos( $gl_event, 'push' ) ){
                return self::error( 'unsupported_event', 'Unsupported GitLab event: ' . $gl_event, array( 'status' => 400 ) );
            }
            $token = (string) $req->get_header( 'X-Gitlab-Token' );
            if( '' === $token || !hash_equals( $secret, $token ) ){
                return self::error( 'signature_mismatch', 'GitLab token mismatch', array( 'status' => 400 ) );
            }
            GIW_Utils::log( 'GitLab webhook event: ' . $gl_event );
            return 'gitlab';
        }

        // Forgejo / Gitea: X-Forgejo-Event or X-Gitea-Event + X-Forgejo-Signature or X-Gitea-Signature
        $gt_event = $req->get_header( 'X-Forgejo-Event' ) ?: $req->get_header( 'X-Gitea-Event' );
        if( $gt_event ){
            if( !in_array( $gt_event, array( 'ping', 'push' ), true ) ){
                return self::error( 'unsupported_event', 'Unsupported event', array( 'status' => 400 ) );
            }
            $got_signature = (string) ( $req->get_header( 'X-Forgejo-Signature' ) ?: $req->get_header( 'X-Gitea-Signature' ) );
            if( '' === $got_signature ){
                return self::error( 'no_secret_configured', 'No signature header', array( 'status' => 401 ) );
            }
            $clean_sig = preg_replace( '/^sha256=/i', '', $got_signature );
            if( !hash_equals( hash_hmac( 'sha256', $body, $secret ), strtolower( (string) $clean_sig ) ) ){
                return self::error( 'signature_mismatch', 'Signature mismatch', array( 'status' => 400 ) );
            }
            if( 'ping' === $gt_event ){
                return 'pong';
            }
            GIW_Utils::log( 'Forgejo/Gitea webhook event: ' . $gt_event );
            return 'forgejo';
        }

        return self::error( 'unknown_provider', 'Unrecognized git host webhook', array( 'status' => 400 ) );

    }

    public static function handle_webhook( WP_REST_Request $req ){

        if( !$req->get_header( 'User-Agent' ) ){
            return self::error( 'no_user_agent', 'No user agent', array( 'status' => 401 ) );
        }

        $verified = self::verify_request( $req );
        if( is_wp_error( $verified ) ){
            return $verified;
        }
        if( 'pong' === $verified ){
            return 'pong';
        }

        $json = $req->get_json_params();
        if( ! is_array( $json ) ){
            return self::error( 'invalid_data', 'Invalid data', array( 'status' => 400 ) );
        }

        $repo_full_name = GIW_Provider::webhook_repo_name( $json );
        if( '' === $repo_full_name ){
            return self::error( 'invalid_data', 'Invalid data', array( 'status' => 400 ) );
        }

        // Load media related WP files to upload images when in REST API mode
        require_once( ABSPATH . 'wp-admin/includes/media.php' );
        require_once( ABSPATH . 'wp-admin/includes/file.php' );
        require_once( ABSPATH . 'wp-admin/includes/image.php' );

        // Local mode: extract repo name and sync from filesystem.
        if( Git_It_Write::is_local_mode() ){
            $parts     = explode( '/', $repo_full_name );
            $repo_name = end( $parts );

            GIW_Utils::log( 'Webhook local mode: syncing repo [' . $repo_name . ']' );

            $result = GIW_Publish_Handler::publish_by_dir_name( $repo_name );

            if( !$result ){
                GIW_Utils::log( 'Webhook: repo not found by name, trying full_name match' );
                $result = GIW_Publish_Handler::publish_by_dir_name( str_replace( '/', '-', $repo_full_name ) );
            }

            GIW_Utils::log( 'Successfully honored webhook event (local mode).' );
            return $result ? $result : self::error( 'repo_not_found', 'Repository not found in base_directory', array( 'status' => 404 ) );
        }

        // API mode.
        $result = GIW_Publish_Handler::publish_by_repo_full_name( $repo_full_name );

        GIW_Utils::log( 'Successfully honored webhook event.' );

        return $result;

    }

    public static function error( $code, $message, $data ){
        GIW_Utils::log( 'Error - ' . $message );
        return new WP_Error( $code, $message, $data );
    }

    public static function check_permission( $request ){
        unset( $request );
        return true;
    }

}

GIW_Webhook::init();
