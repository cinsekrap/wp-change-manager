<?php
/**
 * Settings › ACME Change: paste the connection code from ACME Change.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Settings {

	const PAGE = 'acme-change-connector';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_options_page( __( 'ACME Change', 'acme-change-connector' ), __( 'ACME Change', 'acme-change-connector' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		} );
		add_action( 'admin_post_acme_connector_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_acme_connector_send', array( __CLASS__, 'send_all' ) );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( "You can't change these settings.", 'acme-change-connector' ), 403 );
		}
		check_admin_referer( 'acme_connector_save' );

		if ( isset( $_POST['disconnect'] ) ) {
			delete_option( Acme_Connector_Client::OPTION );
			self::back( 'disconnected' );
		}

		$parsed = Acme_Connector_Client::parse_code( wp_unslash( $_POST['code'] ?? '' ) );
		if ( is_wp_error( $parsed ) ) {
			self::back( 'error', $parsed->get_error_message() );
		}

		update_option( Acme_Connector_Client::OPTION, $parsed, false );

		// Check it works, and learn which fields to send.
		$changes = Acme_Connector_Client::changes();
		if ( is_wp_error( $changes ) ) {
			self::back( 'error', $changes->get_error_message() );
		}
		Acme_Connector_Sender::remember_fields( $changes['read_fields'] ?? array() );
		Acme_Connector_Sender::schedule();
		self::back( 'connected' );
	}

	public static function send_all() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( "You can't do that.", 'acme-change-connector' ), 403 );
		}
		check_admin_referer( 'acme_connector_send' );

		update_option( Acme_Connector_Sender::CURSOR_OPTION, 0, false );
		$sent = Acme_Connector_Sender::catch_up( 500 );
		is_wp_error( $sent ) ? self::back( 'error', $sent->get_error_message() ) : self::back( 'sent', (string) $sent );
	}

	private static function back( $status, $message = '' ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'acme' => $status, 'acme_msg' => rawurlencode( $message ) ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c      = Acme_Connector_Client::connection();
		$status = sanitize_key( $_GET['acme'] ?? '' );
		$msg    = sanitize_text_field( rawurldecode( wp_unslash( $_GET['acme_msg'] ?? '' ) ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'ACME Change', 'acme-change-connector' ); ?></h1>

			<?php if ( 'connected' === $status ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Connected. Approved changes for this website are under Tools › ACME Change.', 'acme-change-connector' ); ?></p></div>
			<?php elseif ( 'disconnected' === $status ) : ?>
				<div class="notice notice-info"><p><?php esc_html_e( 'Disconnected.', 'acme-change-connector' ); ?></p></div>
			<?php elseif ( 'sent' === $status ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( 'Sent %s page to ACME Change.', 'Sent %s pages to ACME Change.', (int) $msg, 'acme-change-connector' ), $msg ) ); ?></p></div>
			<?php elseif ( 'error' === $status ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>

			<p><?php esc_html_e( "This lets editors make this website's approved ACME Change requests from inside WordPress. ACME Change never connects to this website: this website fetches its changes, and says how each went.", 'acme-change-connector' ); ?></p>

			<?php if ( $c ) : ?>
				<p>
					<?php
					/* translators: 1: ACME Change address, 2: website name in ACME Change */
					echo esc_html( sprintf( __( 'Connected to %1$s as %2$s.', 'acme-change-connector' ), $c['url'], $c['site'] ?: __( 'this website', 'acme-change-connector' ) ) );
					?>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'acme_connector_save' ); ?>
				<input type="hidden" name="action" value="acme_connector_save">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="acme-code"><?php esc_html_e( 'Connection code', 'acme-change-connector' ); ?></label></th>
						<td>
							<textarea id="acme-code" name="code" rows="4" class="large-text code" autocomplete="off" <?php echo $c ? '' : 'required'; ?>></textarea>
							<p class="description"><?php esc_html_e( "Make one on this website's page in ACME Change (Configuration › Sites › Edit › WordPress connector), then paste it here.", 'acme-change-connector' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( $c ? __( 'Replace connection', 'acme-change-connector' ) : __( 'Connect', 'acme-change-connector' ) ); ?>
				<?php if ( $c ) : ?>
					<button type="submit" name="disconnect" value="1" class="button-link button-link-delete"><?php esc_html_e( 'Disconnect', 'acme-change-connector' ); ?></button>
				<?php endif; ?>
			</form>

			<?php if ( $c ) : ?>
				<h2><?php esc_html_e( 'Current wording', 'acme-change-connector' ); ?></h2>
				<p><?php esc_html_e( "Pages send ACME Change their wording whenever they're saved, and all of them are sent once a day. Send them all now after connecting.", 'acme-change-connector' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'acme_connector_send' ); ?>
					<input type="hidden" name="action" value="acme_connector_send">
					<?php submit_button( __( 'Send all pages now', 'acme-change-connector' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
