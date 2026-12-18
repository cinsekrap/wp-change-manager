<?php
/**
 * Updates come from ACME Change, not WordPress.org: each website's plugin
 * asks its own ACME Change for the version it ships, and WordPress shows
 * and installs it like any other plugin update. The answer is signed, and
 * the download is checked against its checksum before it's installed.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Updater {

	const SLUG      = 'acme-change-connector';
	const FILE      = 'acme-change-connector/acme-change-connector.php';
	const TRANSIENT = 'acme_connector_update';

	public static function init() {
		// The "Update URI" header's host: WordPress asks this filter, and
		// never WordPress.org, about updates.
		add_filter( 'update_plugins_acme-change-connector', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'forget' ) );
		// Copies installed before updates came from ACME Change: switch
		// automatic updates on once, as a new install does.
		if ( ! get_option( 'acme_connector_auto_update_set' ) ) {
			add_action( 'admin_init', array( __CLASS__, 'auto_update_on' ) );
		}
	}

	/** The latest version, asked at most twice a day. */
	private static function info( $fresh = false ) {
		$info = $fresh ? false : get_transient( self::TRANSIENT );
		if ( false === $info ) {
			$info = Acme_Connector_Client::plugin_info();
			if ( is_wp_error( $info ) || empty( $info['version'] ) ) {
				// Try again in an hour rather than on every page.
				set_transient( self::TRANSIENT, array(), HOUR_IN_SECONDS );
				return null;
			}
			set_transient( self::TRANSIENT, $info, 12 * HOUR_IN_SECONDS );
		}
		return ! empty( $info['version'] ) ? $info : null;
	}

	public static function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( self::FILE !== $plugin_file ) {
			return $update;
		}
		$info = self::info();
		if ( ! $info ) {
			return $update;
		}
		$c = Acme_Connector_Client::connection();
		return array(
			'id'           => $plugin_data['UpdateURI'],
			'slug'         => self::SLUG,
			'version'      => $info['version'],
			'url'          => $c ? $c['url'] : '',
			'package'      => $info['package'],
			'requires'     => $info['requires'] ?? '',
			'requires_php' => $info['requires_php'] ?? '',
			'tested'       => get_bloginfo( 'version' ),
		);
	}

	/** Download the update as this website, and refuse it if it isn't what ACME Change signed. */
	public static function download( $reply, $package, $upgrader, $hook_extra ) {
		$info = self::info();
		if ( false !== $reply || ! $info || $package !== $info['package'] ) {
			return $reply;
		}
		$file = Acme_Connector_Client::download_plugin( $package );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( empty( $info['sha256'] ) || ! hash_equals( $info['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			self::forget();
			return new WP_Error( 'acme_checksum', __( "The update didn't match what ACME Change said it would be, so it wasn't installed. Try again shortly.", 'acme-change-connector' ) );
		}
		return $file;
	}

	/** "View version details" on the Plugins screen. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$info = self::info();
		return (object) array(
			'name'          => 'ACME Change Connector',
			'slug'          => self::SLUG,
			'version'       => $info['version'] ?? ACME_CONNECTOR_VERSION,
			'requires'      => $info['requires'] ?? '',
			'requires_php'  => $info['requires_php'] ?? '',
			'sections'      => array(
				'description' => __( 'Make this website\'s approved ACME Change requests from inside WordPress.', 'acme-change-connector' ),
				'changelog'   => __( 'This plugin is updated with ACME Change. See "What\'s new" in ACME Change.', 'acme-change-connector' ),
			),
		);
	}

	public static function forget() {
		delete_transient( self::TRANSIENT );
	}

	/** On first activation, update automatically. Admins can turn it off on the Plugins screen. */
	public static function auto_update_on() {
		$auto = (array) get_site_option( 'auto_update_plugins', array() );
		if ( ! in_array( self::FILE, $auto, true ) && ! get_option( 'acme_connector_auto_update_set' ) ) {
			$auto[] = self::FILE;
			update_site_option( 'auto_update_plugins', $auto );
		}
		update_option( 'acme_connector_auto_update_set', 1, false );
	}
}
