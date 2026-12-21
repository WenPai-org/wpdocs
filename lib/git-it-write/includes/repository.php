<?php

if( ! defined( 'ABSPATH' ) ) exit;

class GIW_Repository{

    public $repo;

    public $branch;

    public $user;

    public $parsedown;

    public $structure = array();

    public function __construct( $user, $repo, $branch ){

        $this->user = $user;
        $this->repo = $repo;
        $this->branch = $branch;

        $this->build_repo_structure();

    }

    public function get( $url ){

        $headers = GIW_Provider::auth_headers();
        if ( ! isset( $headers['Accept'] ) ) {
            $headers['Accept'] = 'application/json';
        }
        $args = array(
            'headers' => $headers,
        );

        $response = wp_remote_get( $url, $args );

        if( is_wp_error( $response ) ) {
            GIW_Utils::log( 'Error: ' . $response->get_error_message() );
            return false;
        }

        $body = wp_remote_retrieve_body( $response );

        return $body;

    }

    public function get_json( $url ){
        $content = $this->get( $url );
        if( !$content ){
            return false;
        }
        return json_decode( $content );
    }

    public function tree_url(){
        return GIW_Provider::tree_url( $this->user, $this->repo, $this->branch );
    }

    public function raw_url( $file_path ){
        return GIW_Provider::raw_url( $this->user, $this->repo, $this->branch, $file_path );
    }

    public function github_url( $file_path ){
        return GIW_Provider::web_url( $this->user, $this->repo, $this->branch, $file_path );
    }

    public function add_to_structure( $structure, $path_split, $item ){

        if( count( $path_split ) == 1 ){

            $full_file_name = $path_split[0];

            $file_info = pathinfo( $full_file_name );
            $file_slug = $file_info[ 'filename' ];
            $extension = array_key_exists( 'extension', $file_info ) ? $file_info[ 'extension' ] : '';

            $structure[ $file_slug ] = array(
                'type' => 'file',
                'raw_url' => $this->raw_url( $item->path ),
                'github_url' => $this->github_url( $item->path ),
                'rel_url' => $item->path,
                'sha' => $item->sha,
                'file_type' => strtolower( $extension )
            );

            return $structure;

        }else{

            $first_dir = array_shift( $path_split );

            if( !array_key_exists( $first_dir, $structure ) ){
                $structure[ $first_dir ] = array(
                    'items' => array(),
                    'type' => 'directory'
                );
            }

            $structure[ $first_dir ][ 'items' ] = $this->add_to_structure( $structure[ $first_dir ][ 'items' ], $path_split, $item );
            return $structure;
        }

    }

    public function build_repo_structure(){

        GIW_Utils::log( 'Building repo structure ...' );

        $tree = GIW_Provider::fetch_tree( $this->user, $this->repo, $this->branch );

        if( ! $tree ){
            GIW_Utils::log( 'Failed to fetch the repository tree! [' . GIW_Provider::kind() . ' ' . $this->user . '/' . $this->repo . ']' );
            return false;
        }

        foreach( $tree as $item ){
            if( isset( $item->type ) && 'tree' === $item->type ){
                continue;
            }
            if( ! isset( $item->path ) ){
                continue;
            }

            $path = $item->path;
            $path_split = explode( '/', $path );
            $this->structure = $this->add_to_structure( $this->structure, $path_split, $item );
        }

    }

    public function get_item_content( $item_props ){

        $content = $this->get( $item_props[ 'raw_url' ] );

        if( !$content ){
            return false;
        }

        return $content;

    }

}
