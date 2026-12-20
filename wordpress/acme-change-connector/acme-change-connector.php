<?php
/**
 * Plugin Name:       ACME Change Connector
 * Description:       Make this website's approved ACME Change requests from inside WordPress, under Tools › ACME Change, and tick each one off in ACME Change.
 * Version:           1.3.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            ACME Change
 * License:           GPL-2.0-or-later
 * Text Domain:       acme-change-connector
 * Update URI:        https://acme-change-connector
 *
 * Trust runs one way. This website fetches its approved changes from ACME
 * Change with its own key, checks they're signed by ACME Change, and says how
 * each went. ACME Change never connects to WordPress and holds no WordPress
 * passwords. Changes are made by an editor, as that editor.
 */

defined( 'ABSPATH' ) || exit;

define( 'ACME_CONNECTOR_VERSION', '1.3.0' );
define( 'ACME_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );

require_once ACME_CONNECTOR_DIR . 'includes/class-client.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-applier.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-creator.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-sender.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-settings.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-changes-page.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-updater.php';
require_once ACME_CONNECTOR_DIR . 'includes/class-status.php';

add_action( 'plugins_loaded', function () {
	Acme_Connector_Settings::init();
	Acme_Connector_Changes_Page::init();
	Acme_Connector_Creator::init();
	Acme_Connector_Sender::init();
	Acme_Connector_Updater::init();
	Acme_Connector_Status::init();
} );

register_activation_hook( __FILE__, function () {
	Acme_Connector_Sender::schedule();
	Acme_Connector_Updater::auto_update_on();
	update_option( Acme_Connector_Settings::ACTIVATED, 1, false );
} );
register_deactivation_hook( __FILE__, array( 'Acme_Connector_Sender', 'unschedule' ) );
