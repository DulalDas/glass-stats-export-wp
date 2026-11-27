<?php
defined( 'ABSPATH' ) || exit;

class GSE_Collect {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
	}

	public static function enqueue() {
		if ( is_admin() || is_feed() || is_preview() || is_customize_preview() || is_404() ) {
			return;
		}
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}
		wp_enqueue_script( 'gse-beacon', GSE_URL . 'assets/beacon.js', array(), GSE_VERSION, true );
		wp_localize_script( 'gse-beacon', 'GSE', array( 'url' => esc_url_raw( rest_url( 'glass-stats/v1/hit' ) ) ) );
	}

	public static function route() {
		register_rest_route( 'glass-stats/v1', '/hit', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => array( __CLASS__, 'hit' ),
		) );
	}

	public static function device( $ua ) {
		if ( preg_match( '/ipad|tablet|kindle|silk/i', $ua ) ) {
			return 'tablet';
		}
		if ( preg_match( '/mobi|android|iphone|ipod/i', $ua ) ) {
			return 'mobile';
		}
		return 'desktop';
	}

	public static function hit( WP_REST_Request $r ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|headless|curl|wget|python|preview/i', $ua ) ) {
			return new WP_REST_Response( null, 204 );
		}
		$path = (string) $r->get_param( 'p' );
		$path = '/' . ltrim( (string) wp_parse_url( $path, PHP_URL_PATH ), '/' );
		$path = substr( sanitize_text_field( $path ), 0, 190 );
		$ref  = '';
		$rh   = (string) $r->get_param( 'r' );
		if ( '' !== $rh ) {
			$host = strtolower( (string) wp_parse_url( $rh, PHP_URL_HOST ) );
			$self = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$host = preg_replace( '/^www\./', '', $host );
			if ( $host && $host !== preg_replace( '/^www\./', '', $self ) ) {
				$ref = substr( sanitize_text_field( $host ), 0, 100 );
			}
		}
		GSE_Data::hit( $path, $ref, self::device( $ua ) );
		return new WP_REST_Response( null, 204 );
	}
}
