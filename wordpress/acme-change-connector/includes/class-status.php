<?php
/**
 * Tells ACME Change how this plugin is set up, for its setup checklist: the
 * version, whether it updates itself, and whether administrators and editors
 * can edit each type of page that ACME Change makes changes to.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Status {

	const SENT_OPTION = 'acme_connector_status_sent';

	/** The roles checked: whoever uses Tools › ACME Change. */
	const ROLES = array( 'administrator', 'editor' );

	public static function init() {
		// Daily, alongside the pages' catch-up.
		add_action( Acme_Connector_Sender::CRON, array( __CLASS__, 'send' ), 20 );
		// When automatic updates are switched on or off.
		foreach ( array( 'update_site_option_auto_update_plugins', 'add_site_option_auto_update_plugins', 'update_option_auto_update_plugins', 'add_option_auto_update_plugins' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'send_later' ) );
		}
		// And once after each update of the plugin.
		add_action( 'admin_init', function () {
			// At most one try an hour, so a slow ACME Change never slows WordPress.
			if ( Acme_Connector_Client::connection() && get_option( self::SENT_OPTION ) !== ACME_CONNECTOR_VERSION && ! get_transient( 'acme_connector_status_tried' ) ) {
				set_transient( 'acme_connector_status_tried', 1, HOUR_IN_SECONDS );
				self::send();
			}
		} );
	}

	/** Sends once, after the page has finished, however many times it's asked. */
	public static function send_later() {
		if ( Acme_Connector_Client::connection() && ! has_action( 'shutdown', array( __CLASS__, 'send' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'send' ) );
		}
	}

	/** @return array|WP_Error */
	public static function send() {
		$result = Acme_Connector_Client::send_status( self::collect() );
		if ( ! is_wp_error( $result ) ) {
			update_option( self::SENT_OPTION, ACME_CONNECTOR_VERSION, false );
		}
		return $result;
	}

	public static function collect() {
		global $wp_version;

		return array(
			'version'     => ACME_CONNECTOR_VERSION,
			'wordpress'   => (string) $wp_version,
			'php'         => PHP_VERSION,
			'auto_update' => in_array( Acme_Connector_Updater::FILE, (array) get_site_option( 'auto_update_plugins', array() ), true ),
			'permissions' => self::permissions(),
		);
	}

	/**
	 * For each type of page ACME Change can change, which roles can't edit
	 * them, as the plugin only makes changes the editor could make themselves.
	 */
	public static function permissions() {
		$out = array();
		foreach ( array_keys( (array) get_option( Acme_Connector_Sender::FIELDS_OPTION, array() ) ) as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object ) {
				continue;
			}
			$missing = array();
			foreach ( self::ROLES as $name ) {
				$role = get_role( $name );
				if ( $role && self::missing_caps( $role, $object ) ) {
					$missing[] = translate_user_role( wp_roles()->roles[ $name ]['name'] ?? ucfirst( $name ) );
				}
			}
			$out[] = array(
				'post_type' => $type,
				'label'     => $object->labels->name,
				'missing'   => $missing,
			);
		}
		return $out;
	}

	/** Gives the Administrator role whatever it lacks to edit those types of page. */
	public static function grant_admins() {
		$role  = get_role( 'administrator' );
		$given = 0;
		if ( ! $role ) {
			return 0;
		}
		foreach ( array_keys( (array) get_option( Acme_Connector_Sender::FIELDS_OPTION, array() ) ) as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object ) {
				continue;
			}
			foreach ( self::missing_caps( $role, $object ) as $cap ) {
				$role->add_cap( $cap );
				++$given;
			}
		}
		return $given;
	}

	private static function missing_caps( WP_Role $role, WP_Post_Type $object ) {
		$needed = array( $object->cap->edit_posts, $object->cap->edit_others_posts, $object->cap->edit_published_posts );
		return array_values( array_filter( array_unique( $needed ), fn ( $cap ) => ! $role->has_cap( $cap ) ) );
	}
}
