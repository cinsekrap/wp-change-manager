<?php
/**
 * Talks to ACME Change: fetches this website's waiting changes, reports how
 * they went, and sends page field values. Every answer must carry ACME
 * Change's signature, checked against the public key in the connection code.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Client {

	const OPTION = 'acme_connector_connection';

	/**
	 * The connection, with its key unlocked. The key is kept encrypted with
	 * this website's own secret keys from wp-config.php, so a copy of the
	 * database alone doesn't give it away. One saved before 1.4 is encrypted
	 * the first time it's read.
	 *
	 * @return array{url:string,key:string,public_key:string,site:string}|null
	 */
	public static function connection() {
		$c = get_option( self::OPTION );
		if ( ! is_array( $c ) || empty( $c['url'] ) || empty( $c['public_key'] ) ) {
			return null;
		}

		if ( ! empty( $c['key'] ) ) {
			self::save_connection( $c );
			return $c;
		}

		$key = self::unlock( (string) ( $c['key_box'] ?? '' ) );
		if ( null === $key ) {
			return null; // The website's secret keys changed: connect again.
		}
		unset( $c['key_box'] );
		$c['key'] = $key;
		return $c;
	}

	/** Saves a connection with its key encrypted. */
	public static function save_connection( array $c ) {
		$nonce        = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$c['key_box'] = base64_encode( $nonce . sodium_crypto_secretbox( (string) $c['key'], $nonce, self::lock_key() ) );
		unset( $c['key'] );
		update_option( self::OPTION, $c, false );
	}

	/** Whether there's a saved connection this website can no longer unlock. */
	public static function is_locked_out() {
		$c = get_option( self::OPTION );
		return is_array( $c ) && ! empty( $c['key_box'] ) && null === self::unlock( (string) $c['key_box'] );
	}

	private static function unlock( $box ) {
		$raw = base64_decode( $box, true );
		if ( ! $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$key = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::lock_key() );
		return false === $key ? null : $key;
	}

	private static function lock_key() {
		return sodium_crypto_generichash( 'acme-change-connector|' . wp_salt( 'auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Reads a connection code from ACME Change.
	 *
	 * @return array|WP_Error
	 */
	public static function parse_code( $code ) {
		$code = trim( (string) $code );
		$json = base64_decode( strtr( $code, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $code ) % 4 ) % 4 ), true );
		$data = $json ? json_decode( $json, true ) : null;

		if ( ! is_array( $data ) || 1 !== ( $data['v'] ?? null ) || empty( $data['url'] ) || empty( $data['key'] ) || empty( $data['public_key'] ) ) {
			return new WP_Error( 'acme_code', __( "That isn't a connection code. Copy it again from the website's page in ACME Change.", 'acme-change-connector' ) );
		}
		if ( 'https' !== wp_parse_url( $data['url'], PHP_URL_SCHEME ) && ! ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE ) ) {
			return new WP_Error( 'acme_code', __( 'ACME Change must be on https.', 'acme-change-connector' ) );
		}
		$public_key = base64_decode( $data['public_key'], true );
		if ( ! $public_key || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $public_key ) ) {
			return new WP_Error( 'acme_code', __( "That connection code's signing key is damaged. Copy it again.", 'acme-change-connector' ) );
		}

		return array(
			'url'        => untrailingslashit( esc_url_raw( $data['url'] ) ),
			'key'        => sanitize_text_field( $data['key'] ),
			'public_key' => $data['public_key'],
			'site'       => sanitize_text_field( $data['site'] ?? '' ),
		);
	}

	/** The ACME Change address this download came with, if any. */
	public static function bundled_address() {
		$file = ACME_CONNECTOR_DIR . 'acme-change-address.txt';
		return is_readable( $file ) ? untrailingslashit( esc_url_raw( trim( (string) file_get_contents( $file ) ) ) ) : '';
	}

	/**
	 * Swaps the one-time pass from the Connect button for this website's
	 * connection, and checks it came from the ACME Change that was asked.
	 *
	 * @return array|WP_Error The connection, as parse_code() gives it.
	 */
	public static function claim( $url, $grant ) {
		$response = wp_remote_post( $url . '/connector/v1/claim', array(
			'timeout' => 15,
			'headers' => array( 'Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => 'ACME Change Connector/' . ACME_CONNECTOR_VERSION ),
			'body'    => wp_json_encode( array( 'grant' => (string) $grant ) ),
		) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'acme_unreachable', sprintf( __( "Couldn't reach ACME Change: %s", 'acme-change-connector' ), $response->get_error_message() ) );
		}
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'acme_claim', __( 'That connection expired or was already used. Click Connect to ACME Change again.', 'acme-change-connector' ) );
		}

		$raw    = wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );
		$parsed = self::parse_code( is_array( $data ) ? ( $data['code'] ?? '' ) : '' );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$signature = base64_decode( (string) wp_remote_retrieve_header( $response, 'x-acme-signature' ), true );
		if ( ! $signature || ! sodium_crypto_sign_verify_detached( $signature, $raw, base64_decode( $parsed['public_key'], true ) ) ) {
			return new WP_Error( 'acme_signature', __( "ACME Change's answer wasn't signed, so it was ignored.", 'acme-change-connector' ) );
		}
		if ( untrailingslashit( $parsed['url'] ) !== untrailingslashit( $url ) ) {
			return new WP_Error( 'acme_claim', __( 'That connection is for a different ACME Change, so it was ignored.', 'acme-change-connector' ) );
		}
		return $parsed;
	}

	/** @return array|WP_Error */
	public static function send_status( array $status ) {
		return self::request( 'POST', '/connector/v1/status', $status );
	}

	/** @return array|WP_Error */
	public static function changes() {
		return self::request( 'GET', '/connector/v1/changes' );
	}

	/** @return array|WP_Error */
	/** The plugin version ACME Change ships, with its download's checksum. */
	public static function plugin_info() {
		return self::request( 'GET', '/connector/v1/plugin' );
	}

	/** Download the plugin to a temporary file, as this website. */
	public static function download_plugin( $url ) {
		$c = self::connection();
		if ( ! $c || 0 !== strpos( $url, $c['url'] . '/connector/v1/' ) ) {
			return new WP_Error( 'acme_download', __( 'That download is not from ACME Change.', 'acme-change-connector' ) );
		}
		$file     = wp_tempnam( 'acme-change-connector.zip' );
		$response = wp_remote_get( $url, array(
			'timeout'  => 60,
			'stream'   => true,
			'filename' => $file,
			'headers'  => array( 'Authorization' => 'Bearer ' . $c['key'] ),
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'acme_download', __( "Couldn't download the update from ACME Change.", 'acme-change-connector' ) );
		}
		return $file;
	}

	public static function report( array $results ) {
		if ( ! $results ) {
			return array( 'recorded' => 0 );
		}
		$user = wp_get_current_user();
		return self::request( 'POST', '/connector/v1/results', array(
			'by'      => $user && $user->exists() ? $user->display_name : 'WordPress',
			'results' => array_values( $results ),
		) );
	}

	/** @return array|WP_Error */
	/** New content drafted, published or its draft deleted. */
	public static function report_drafts( array $results, $by = null ) {
		if ( ! $results ) {
			return array( 'recorded' => 0 );
		}
		if ( null === $by ) {
			$user = wp_get_current_user();
			$by   = $user && $user->exists() ? $user->display_name : 'WordPress';
		}
		return self::request( 'POST', '/connector/v1/drafts', array(
			'by'      => $by,
			'results' => array_values( $results ),
		) );
	}

	public static function send_pages( array $pages ) {
		return self::request( 'POST', '/connector/v1/pages', array( 'pages' => array_values( $pages ) ) );
	}

	/** @return array|WP_Error */
	private static function request( $method, $path, $body = null ) {
		$c = self::connection();
		if ( ! $c ) {
			return new WP_Error( 'acme_not_connected', __( 'Not connected to ACME Change yet. Connect it under Settings › ACME Change.', 'acme-change-connector' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $c['key'],
				'Accept'        => 'application/json',
				'User-Agent'    => 'ACME Change Connector/' . ACME_CONNECTOR_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $c['url'] . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'acme_unreachable', sprintf( __( "Couldn't reach ACME Change: %s", 'acme-change-connector' ), $response->get_error_message() ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		if ( 401 === $code ) {
			return new WP_Error( 'acme_key', __( 'ACME Change no longer recognises this website’s connection code. Make a new one on the website’s page in ACME Change and paste it in.', 'acme-change-connector' ) );
		}
		if ( 200 !== $code ) {
			return new WP_Error( 'acme_http', sprintf( __( 'ACME Change answered with an error (%d). Try again shortly.', 'acme-change-connector' ), $code ) );
		}

		// Only believe answers ACME Change signed.
		$signature = base64_decode( (string) wp_remote_retrieve_header( $response, 'x-acme-signature' ), true );
		$public    = base64_decode( $c['public_key'], true );
		if ( ! $signature || ! $public || ! sodium_crypto_sign_verify_detached( $signature, $raw, $public ) ) {
			return new WP_Error( 'acme_signature', __( "ACME Change's answer wasn't signed with its key, so it was ignored. If ACME Change has moved, make a new connection code.", 'acme-change-connector' ) );
		}

		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : new WP_Error( 'acme_json', __( "ACME Change's answer couldn't be read.", 'acme-change-connector' ) );
	}
}
