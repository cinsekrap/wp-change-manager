<?php
/**
 * Sends ACME Change what pages say now, so it can show requesters the
 * current wording. Only the fields ACME Change asks for, only published
 * pages, and only out: ACME Change never reads from WordPress.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Sender {

	const FIELDS_OPTION = 'acme_connector_read_fields';
	const CURSOR_OPTION = 'acme_connector_send_cursor';
	const CRON          = 'acme_connector_send_pages';
	const BATCH         = 25;

	public static function init() {
		add_action( 'acf/save_post', array( __CLASS__, 'on_save' ), 20 );
		add_action( self::CRON, array( __CLASS__, 'catch_up' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Which fields to send for each post type, as ACME Change last said. */
	public static function remember_fields( $fields ) {
		if ( is_array( $fields ) ) {
			update_option( self::FIELDS_OPTION, $fields, false );
		}
	}

	private static function fields_for( $post_type ) {
		$all = get_option( self::FIELDS_OPTION, array() );
		return is_array( $all[ $post_type ] ?? null ) ? $all[ $post_type ] : array();
	}

	public static function on_save( $post_id ) {
		if ( ! is_numeric( $post_id ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! Acme_Connector_Client::connection() ) {
			return;
		}
		$page = self::page( (int) $post_id );
		if ( $page ) {
			Acme_Connector_Client::send_pages( array( $page ) );
		}
	}

	/** Sends one page now, after the connector changed it. */
	public static function send( $post_id ) {
		$page = self::page( (int) $post_id );
		if ( $page ) {
			Acme_Connector_Client::send_pages( array( $page ) );
		}
	}

	/** What a published page's fields say, or null if it isn't one ACME Change reads. */
	private static function page( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! function_exists( 'get_field' ) ) {
			return null;
		}
		$keys = self::fields_for( $post->post_type );
		if ( ! $keys ) {
			return null;
		}

		$fields = array();
		foreach ( $keys as $key ) {
			$fields[ $key ] = get_field( $key, $post_id, false );
		}

		return array(
			'path'      => wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH ),
			'post_id'   => $post_id,
			'post_type' => $post->post_type,
			'modified'  => get_post_modified_time( 'c', true, $post ),
			'fields'    => $fields,
		);
	}

	/**
	 * Works through every page ACME Change reads, a few at a time, so it has
	 * them all even if some were changed without saving through WordPress.
	 *
	 * @return int|WP_Error pages sent this run
	 */
	public static function catch_up( $max = 200 ) {
		$types = array_keys( (array) get_option( self::FIELDS_OPTION, array() ) );
		if ( ! $types || ! Acme_Connector_Client::connection() ) {
			return 0;
		}

		$offset = (int) get_option( self::CURSOR_OPTION, 0 );
		$ids    = get_posts( array(
			'post_type'        => $types,
			'post_status'      => 'publish',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'posts_per_page'   => $max,
			'offset'           => $offset,
			'fields'           => 'ids',
			'suppress_filters' => true,
		) );

		$sent = 0;
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			$pages  = array_values( array_filter( array_map( array( __CLASS__, 'page' ), $chunk ) ) );
			$result = $pages ? Acme_Connector_Client::send_pages( $pages ) : array();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$sent   += count( $pages );
			$offset += count( $chunk );
			update_option( self::CURSOR_OPTION, $offset, false );
		}

		// Reached the end: start from the beginning next time.
		if ( count( $ids ) < $max ) {
			update_option( self::CURSOR_OPTION, 0, false );
		}
		return $sent;
	}
}
