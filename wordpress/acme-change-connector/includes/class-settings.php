<?php
/**
 * Settings › ACME Change: connect this website to ACME Change with one
 * button (or a pasted connection code), check people can make the changes,
 * and send the pages' wording.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Settings {

	const PAGE          = 'acme-change-connector';
	const STATE         = 'acme_connector_state_';
	const ACTIVATED     = 'acme_connector_just_activated';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_options_page( __( 'ACME Change', 'acme-change-connector' ), __( 'ACME Change', 'acme-change-connector' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		} );
		add_action( 'admin_post_acme_connector_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_acme_connector_finish', array( __CLASS__, 'finish' ) );
		add_action( 'admin_post_acme_connector_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_acme_connector_send', array( __CLASS__, 'send_all' ) );
		add_action( 'admin_post_acme_connector_grant', array( __CLASS__, 'grant' ) );

		// Straight to these settings after the plugin is activated.
		add_action( 'admin_init', function () {
			if ( get_option( self::ACTIVATED ) && current_user_can( 'manage_options' ) && ! wp_doing_ajax() && ! isset( $_GET['activate-multi'] ) ) {
				delete_option( self::ACTIVATED );
				if ( ! Acme_Connector_Client::connection() ) {
					wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
					exit;
				}
			}
		} );
	}

	/** The Connect button: off to ACME Change, to approve this website. */
	public static function start() {
		self::guard( 'acme_connector_start' );

		$url = untrailingslashit( esc_url_raw( trim( wp_unslash( $_POST['url'] ?? '' ) ) ) );
		$ok  = $url && ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) || ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE ) );
		if ( ! $ok ) {
			self::back( 'error', __( "That isn't an ACME Change address. It starts with https://", 'acme-change-connector' ) );
		}

		$state = wp_generate_password( 32, false, false );
		set_transient( self::STATE . get_current_user_id(), array( 'state' => $state, 'url' => $url ), 15 * MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- ACME Change is another website.
		wp_redirect( $url . '/admin/connect-wordpress?' . http_build_query( array(
			'return' => admin_url( 'admin-post.php?action=acme_connector_finish' ),
			'state'  => $state,
		) ) );
		exit;
	}

	/** Back from ACME Change with a one-time pass: swap it for the connection. */
	public static function finish() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( "You can't change these settings.", 'acme-change-connector' ), 403 );
		}
		$saved = get_transient( self::STATE . get_current_user_id() );
		delete_transient( self::STATE . get_current_user_id() );
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) );
		if ( ! is_array( $saved ) || '' === $state || ! hash_equals( (string) $saved['state'], $state ) ) {
			self::back( 'error', __( "That connection didn't start here, or took too long. Click Connect to ACME Change again.", 'acme-change-connector' ) );
		}

		$parsed = Acme_Connector_Client::claim( $saved['url'], sanitize_text_field( wp_unslash( $_GET['acme_grant'] ?? '' ) ) );
		if ( is_wp_error( $parsed ) ) {
			self::back( 'error', $parsed->get_error_message() );
		}
		self::connected( $parsed );
	}

	/** Connecting with a pasted connection code instead. */
	public static function save() {
		self::guard( 'acme_connector_save' );

		if ( isset( $_POST['disconnect'] ) ) {
			delete_option( Acme_Connector_Client::OPTION );
			self::back( 'disconnected' );
		}

		$parsed = Acme_Connector_Client::parse_code( wp_unslash( $_POST['code'] ?? '' ) );
		if ( is_wp_error( $parsed ) ) {
			self::back( 'error', $parsed->get_error_message() );
		}
		self::connected( $parsed );
	}

	/** Keeps the connection, checks it works, then tells ACME Change everything. */
	private static function connected( array $connection ) {
		Acme_Connector_Client::save_connection( $connection );

		// Check it works, and learn which fields to send.
		$changes = Acme_Connector_Client::changes();
		if ( is_wp_error( $changes ) ) {
			self::back( 'error', $changes->get_error_message() );
		}
		Acme_Connector_Sender::remember_fields( $changes['read_fields'] ?? array() );
		Acme_Connector_Sender::schedule();
		Acme_Connector_Status::send();

		update_option( Acme_Connector_Sender::CURSOR_OPTION, 0, false );
		$sent = Acme_Connector_Sender::catch_up( 500 );
		self::back( 'connected', is_wp_error( $sent ) ? '' : (string) $sent );
	}

	public static function send_all() {
		self::guard( 'acme_connector_send' );

		update_option( Acme_Connector_Sender::CURSOR_OPTION, 0, false );
		$sent = Acme_Connector_Sender::catch_up( 500 );
		is_wp_error( $sent ) ? self::back( 'error', $sent->get_error_message() ) : self::back( 'sent', (string) $sent );
	}

	public static function grant() {
		self::guard( 'acme_connector_grant' );

		$given = Acme_Connector_Status::grant_admins();
		Acme_Connector_Status::send();
		self::back( 'granted', (string) $given );
	}

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( "You can't change these settings.", 'acme-change-connector' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private static function back( $status, $message = '' ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'acme' => $status, 'acme_msg' => rawurlencode( $message ) ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	private static function post_form( $action, $fields, $button, $class = 'primary' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<?php echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below. ?>
			<?php submit_button( $button, $class, 'submit', false ); ?>
		</form>
		<?php
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c      = Acme_Connector_Client::connection();
		$status = sanitize_key( $_GET['acme'] ?? '' );
		$msg    = sanitize_text_field( rawurldecode( wp_unslash( $_GET['acme_msg'] ?? '' ) ) );
		$url    = $c['url'] ?? Acme_Connector_Client::bundled_address();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'ACME Change', 'acme-change-connector' ); ?></h1>

			<?php if ( 'connected' === $status ) : ?>
				<div class="notice notice-success"><p>
					<?php esc_html_e( 'Connected. Approved changes for this website will appear under Tools › ACME Change.', 'acme-change-connector' ); ?>
					<?php if ( '' !== $msg ) : ?>
						<?php echo esc_html( sprintf( _n( 'Sent the wording of %s page to ACME Change.', 'Sent the wording of %s pages to ACME Change.', (int) $msg, 'acme-change-connector' ), $msg ) ); ?>
					<?php endif; ?>
				</p></div>
			<?php elseif ( 'disconnected' === $status ) : ?>
				<div class="notice notice-info"><p><?php esc_html_e( 'Disconnected.', 'acme-change-connector' ); ?></p></div>
			<?php elseif ( 'sent' === $status ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( 'Sent %s page to ACME Change.', 'Sent %s pages to ACME Change.', (int) $msg, 'acme-change-connector' ), $msg ) ); ?></p></div>
			<?php elseif ( 'granted' === $status ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Administrators can now edit those types of page.', 'acme-change-connector' ); ?></p></div>
			<?php elseif ( 'error' === $status ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>

			<p><?php esc_html_e( "This lets editors make this website's approved ACME Change requests from inside WordPress. ACME Change never connects to this website: this website fetches its changes, and says how each went.", 'acme-change-connector' ); ?></p>

			<?php if ( ! $c ) : ?>
				<?php if ( Acme_Connector_Client::is_locked_out() ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( "This website's saved connection can't be read any more, probably because its secret keys in wp-config.php were changed. Connect again below.", 'acme-change-connector' ); ?></p></div>
				<?php endif; ?>
				<h2><?php esc_html_e( 'Connect to ACME Change', 'acme-change-connector' ); ?></h2>
				<p><?php esc_html_e( "Click the button. ACME Change opens so you can approve this website (sign in if it asks), then you'll come straight back here.", 'acme-change-connector' ); ?></p>
				<?php
				self::post_form(
					'acme_connector_start',
					'<p><label for="acme-url"><strong>' . esc_html__( 'ACME Change address', 'acme-change-connector' ) . '</strong></label><br>'
						. '<input type="url" id="acme-url" name="url" class="regular-text" required placeholder="https://" value="' . esc_attr( $url ) . '"></p>',
					__( 'Connect to ACME Change', 'acme-change-connector' )
				);
				?>
				<details style="margin-top:2em">
					<summary><?php esc_html_e( 'Connect with a code instead', 'acme-change-connector' ); ?></summary>
					<?php self::code_form( false ); ?>
				</details>
			<?php else : ?>
				<p><strong>
					<?php
					/* translators: 1: ACME Change address, 2: website name in ACME Change */
					echo esc_html( sprintf( __( 'Connected to %1$s as %2$s.', 'acme-change-connector' ), $c['url'], $c['site'] ?: __( 'this website', 'acme-change-connector' ) ) );
					?>
				</strong></p>

				<?php self::permissions_panel(); ?>

				<h2><?php esc_html_e( 'Current wording', 'acme-change-connector' ); ?></h2>
				<p><?php esc_html_e( "Pages send ACME Change their wording whenever they're saved, and all of them are sent once a day.", 'acme-change-connector' ); ?></p>
				<?php self::post_form( 'acme_connector_send', '', __( 'Send all pages now', 'acme-change-connector' ), 'secondary' ); ?>

				<details style="margin-top:2em">
					<summary><?php esc_html_e( 'Replace or remove the connection', 'acme-change-connector' ); ?></summary>
					<p><?php esc_html_e( 'To reconnect, disconnect here, then click Connect to ACME Change again. Or paste a new connection code.', 'acme-change-connector' ); ?></p>
					<?php self::code_form( true ); ?>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Who can't edit which types of page, with a fix for administrators. */
	private static function permissions_panel() {
		$blocked = array_filter( Acme_Connector_Status::permissions(), fn ( $p ) => $p['missing'] );
		if ( ! $blocked ) {
			return;
		}
		$admins_blocked = false;
		$names          = fn ( $roles ) => implode( ', ', array_map( fn ( $r ) => translate_user_role( wp_roles()->roles[ $r ]['name'] ?? ucfirst( $r ) ), $roles ) );
		?>
		<div class="notice notice-warning inline" style="padding:12px 16px">
			<p><strong><?php esc_html_e( "Some people can't edit some types of page", 'acme-change-connector' ); ?></strong></p>
			<p><?php esc_html_e( "The plugin only makes a change if the person clicking could edit that page themselves, so these changes would be refused:", 'acme-change-connector' ); ?></p>
			<ul style="list-style:disc;padding-left:20px">
				<?php foreach ( $blocked as $p ) : ?>
					<?php $admins_blocked = $admins_blocked || in_array( 'administrator', $p['missing'], true ); ?>
					<li><?php echo esc_html( sprintf( __( '%1$s: %2$s can’t edit these', 'acme-change-connector' ), $p['label'], $names( $p['missing'] ) ) ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $admins_blocked ) : ?>
				<?php self::post_form( 'acme_connector_grant', '', __( 'Give administrators these permissions', 'acme-change-connector' ) ); ?>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( "Editors aren't changed automatically: decide whether they should edit these, and give them the permissions in your usual way if so.", 'acme-change-connector' ); ?></p>
		</div>
		<?php
	}

	private static function code_form( $connected ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'acme_connector_save' ); ?>
			<input type="hidden" name="action" value="acme_connector_save">
			<p><label for="acme-code"><?php esc_html_e( 'Connection code', 'acme-change-connector' ); ?></label></p>
			<textarea id="acme-code" name="code" rows="4" class="large-text code" autocomplete="off" <?php echo $connected ? '' : 'required'; ?>></textarea>
			<p class="description"><?php esc_html_e( "Make one on this website's page in ACME Change (Configuration › Sites › Edit › WordPress connector), then paste it here.", 'acme-change-connector' ); ?></p>
			<?php submit_button( $connected ? __( 'Replace connection', 'acme-change-connector' ) : __( 'Connect with this code', 'acme-change-connector' ), 'secondary', 'submit', false ); ?>
			<?php if ( $connected ) : ?>
				<button type="submit" name="disconnect" value="1" formnovalidate class="button-link button-link-delete" style="margin-left:1em"><?php esc_html_e( 'Disconnect', 'acme-change-connector' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}
}
