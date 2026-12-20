<?php
/**
 * New content from ACME Change, made into a draft post here.
 *
 * ACME Change sends the post type, the title and each section it can place,
 * by ACF field key. This makes a draft with those filled in; an editor adds
 * the rest (pictures, links to other pages) and publishes it. Publishing it,
 * or deleting the draft, is reported back, so ACME Change knows where the
 * content went live. Nothing here ever publishes.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Creator {

	const META         = '_acme_change_request';
	const META_REF     = '_acme_change_reference';
	const META_BY_HAND = '_acme_change_by_hand';
	const META_UNSENT  = '_acme_change_unsent';

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'admin_notices', array( __CLASS__, 'edit_screen_notice' ) );
	}

	/** The draft already made for a request here, if there is one. */
	public static function existing( $request_id ) {
		$ids = get_posts( array(
			'post_type'      => 'any',
			'post_status'    => array( 'draft', 'pending', 'future', 'private', 'publish' ),
			'meta_key'       => self::META,
			'meta_value'     => (string) (int) $request_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		) );
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Makes the draft, or finds the one already made.
	 *
	 * @return int|WP_Error the post ID
	 */
	public static function create( array $item ) {
		$type = sanitize_key( $item['post_type'] ?? '' );
		$obj  = $type ? get_post_type_object( $type ) : null;
		if ( ! $obj ) {
			return new WP_Error( 'acme_create', __( "This website doesn't have that type of page.", 'acme-change-connector' ) );
		}
		if ( ! current_user_can( $obj->cap->create_posts ) ) {
			return new WP_Error( 'acme_create', sprintf( __( "You can't create %s.", 'acme-change-connector' ), $obj->labels->name ) );
		}
		if ( ! function_exists( 'update_field' ) ) {
			return new WP_Error( 'acme_create', __( 'The theme\'s fields aren\'t available (ACF is missing).', 'acme-change-connector' ) );
		}

		$found = self::existing( $item['id'] ?? 0 );
		if ( $found ) {
			return $found;
		}

		$post_id = wp_insert_post( array(
			'post_type'   => $type,
			'post_status' => 'draft',
			'post_title'  => sanitize_text_field( $item['title'] ?? '' ),
			'post_author' => get_current_user_id(),
		), true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, self::META, (string) (int) $item['id'] );
		update_post_meta( $post_id, self::META_REF, sanitize_text_field( $item['reference'] ?? '' ) );
		update_post_meta( $post_id, self::META_BY_HAND, array_map( fn( $h ) => array(
			'section' => sanitize_text_field( $h['section'] ?? '' ),
			'text'    => sanitize_textarea_field( $h['text'] ?? '' ),
		), (array) ( $item['by_hand'] ?? array() ) ) );

		self::fill( $post_id, (array) ( $item['fields'] ?? array() ) );

		return $post_id;
	}

	/**
	 * Writes each section into its field. Sections inside a group (the
	 * theme keeps its links in one) are gathered and the group saved once.
	 */
	private static function fill( $post_id, array $fields ) {
		$groups = array();
		foreach ( $fields as $field ) {
			$value = self::value( $field );
			if ( null === $value || empty( $field['key'] ) ) {
				continue;
			}
			if ( ! empty( $field['parent'] ) ) {
				$groups[ $field['parent'] ][ $field['key'] ] = $value;
			} else {
				update_field( $field['key'], $value, $post_id );
			}
		}
		foreach ( $groups as $parent => $values ) {
			$group = (array) get_field( $parent, $post_id, false );
			update_field( $parent, array_merge( $group, $values ), $post_id );
		}
	}

	private static function value( array $field ) {
		switch ( $field['type'] ?? '' ) {
			case 'text':
				return wp_kses_post( (string) ( $field['value'] ?? '' ) );
			case 'flexible':
				// One text block in the theme's flexible content.
				return array( array(
					'acf_fc_layout' => sanitize_key( $field['layout'] ?? '' ),
					$field['sub']   => wp_kses_post( (string) ( $field['value'] ?? '' ) ),
				) );
			case 'group':
				return self::clean_row( (array) ( $field['value'] ?? array() ) );
			case 'repeater':
				return array_values( array_map( array( __CLASS__, 'clean_row' ), (array) ( $field['rows'] ?? array() ) ) );
		}
		return null;
	}

	private static function clean_row( $row ) {
		$out = array();
		foreach ( (array) $row as $key => $value ) {
			$out[ sanitize_text_field( $key ) ] = is_array( $value )
				? array(
					'url'    => esc_url_raw( $value['url'] ?? '' ),
					'title'  => sanitize_text_field( $value['title'] ?? '' ),
					'target' => '',
				)
				: wp_kses_post( (string) $value );
		}
		return $out;
	}

	/** Tells ACME Change, remembering to try again if it can't be reached. */
	public static function tell( $post_id, $status ) {
		$request_id = (int) get_post_meta( $post_id, self::META, true );
		if ( ! $request_id ) {
			return;
		}
		$result = array( 'id' => $request_id, 'status' => $status, 'post_id' => (int) $post_id );
		if ( 'published' === $status ) {
			$result['url']   = get_permalink( $post_id );
			$result['title'] = get_the_title( $post_id );
		}
		$sent = Acme_Connector_Client::report_drafts( array( $result ) );
		if ( is_wp_error( $sent ) ) {
			update_post_meta( $post_id, self::META_UNSENT, $status );
		} else {
			delete_post_meta( $post_id, self::META_UNSENT );
		}
		return $sent;
	}

	/** Anything ACME Change couldn't be told before, tried again. */
	public static function resend_unsent() {
		$ids = get_posts( array(
			'post_type'      => 'any',
			'post_status'    => 'any',
			'meta_key'       => self::META_UNSENT,
			'posts_per_page' => 20,
			'fields'         => 'ids',
		) );
		foreach ( $ids as $id ) {
			$status = get_post_meta( $id, self::META_UNSENT, true );
			if ( in_array( $status, array( 'drafted', 'published' ), true ) ) {
				self::tell( $id, $status );
			}
		}
	}

	public static function on_status( $new, $old, $post ) {
		if ( 'publish' === $new && 'publish' !== $old && get_post_meta( $post->ID, self::META, true ) ) {
			self::tell( $post->ID, 'published' );
		}
	}

	/** A draft deleted before it was published goes back on the list. */
	public static function on_delete( $post_id ) {
		$request_id = (int) get_post_meta( $post_id, self::META, true );
		if ( $request_id && 'publish' !== get_post_status( $post_id ) ) {
			Acme_Connector_Client::report_drafts( array( array( 'id' => $request_id, 'status' => 'discarded' ) ) );
			delete_post_meta( $post_id, self::META );
		}
	}

	/** On the draft's edit screen: what ACME Change couldn't fill in. */
	public static function edit_screen_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! $post || 'publish' === $post->post_status ) {
			return;
		}
		$ref = get_post_meta( $post->ID, self::META_REF, true );
		if ( ! $ref ) {
			return;
		}
		$by_hand = (array) get_post_meta( $post->ID, self::META_BY_HAND, true );

		echo '<div class="notice notice-info"><p><strong>' . esc_html( sprintf( __( 'Drafted from ACME Change (%s).', 'acme-change-connector' ), $ref ) ) . '</strong> ';
		echo esc_html__( 'Check it, add pictures and links to other pages, then publish it. ACME Change is told when it goes live.', 'acme-change-connector' ) . '</p>';
		if ( $by_hand ) {
			echo '<p>' . esc_html__( 'Still to add by hand:', 'acme-change-connector' ) . '</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $by_hand as $h ) {
				echo '<li><strong>' . esc_html( $h['section'] ?? '' ) . ':</strong> <span style="white-space:pre-wrap">' . esc_html( $h['text'] ?? '' ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
}
