<?php
/**
 * Tools › ACME Change: every approved change waiting for this website, with
 * what the page says now beside what it should say. Make a change here, or
 * make it by hand and mark it done, or skip it with a reason. ACME Change is
 * told how each went.
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Changes_Page {

	const PAGE = 'acme-change';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_management_page( __( 'ACME Change', 'acme-change-connector' ), __( 'ACME Change', 'acme-change-connector' ), 'edit_posts', self::PAGE, array( __CLASS__, 'render' ) );
		} );
		add_action( 'admin_post_acme_connector_act', array( __CLASS__, 'act' ) );
	}

	/** @return array|WP_Error */
	private static function fetch() {
		Acme_Connector_Creator::resend_unsent();
		$feed = Acme_Connector_Client::changes();
		if ( ! is_wp_error( $feed ) ) {
			Acme_Connector_Sender::remember_fields( $feed['read_fields'] ?? array() );
		}
		return $feed;
	}

	public static function act() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( "You can't make changes.", 'acme-change-connector' ), 403 );
		}
		check_admin_referer( 'acme_connector_act' );

		$feed = self::fetch();
		if ( is_wp_error( $feed ) ) {
			self::back( array( 'acme_error' => $feed->get_error_message() ) );
		}
		// New content: make it into a draft post.
		if ( ! empty( $_POST['act'] ) && 0 === strpos( sanitize_text_field( wp_unslash( $_POST['act'] ) ), 'create:' ) ) {
			$id   = (int) substr( sanitize_text_field( wp_unslash( $_POST['act'] ) ), 7 );
			$item = null;
			foreach ( $feed['new_content'] ?? array() as $new ) {
				if ( (int) $new['id'] === $id ) {
					$item = $new;
				}
			}
			if ( ! $item ) {
				self::back( array( 'acme_error' => __( 'That content is no longer waiting to be drafted.', 'acme-change-connector' ) ) );
			}
			$post_id = Acme_Connector_Creator::create( $item );
			if ( is_wp_error( $post_id ) ) {
				self::back( array( 'acme_error' => $item['reference'] . ': ' . $post_id->get_error_message() ) );
			}
			$told = Acme_Connector_Creator::tell( $post_id, 'drafted' );
			$args = array( 'acme_drafted' => $post_id );
			if ( is_wp_error( $told ) ) {
				$args['acme_error'] = __( "The draft was made, but ACME Change couldn't be told yet. It will be told next time this page opens.", 'acme-change-connector' );
			}
			self::back( $args );
		}

		$changes = array();
		foreach ( $feed['changes'] ?? array() as $change ) {
			$changes[ (int) $change['id'] ] = $change;
		}

		$rows    = array_map( 'intval', (array) ( $_POST['row'] ?? array() ) );
		$reasons = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['reason'] ?? array() ) ) );
		$todo    = array(); // id => what to do

		if ( ! empty( $_POST['act'] ) ) {
			[ $what, $id ] = array_pad( explode( ':', sanitize_text_field( wp_unslash( $_POST['act'] ) ), 2 ), 2, 0 );
			$todo[ (int) $id ] = $what;
		} elseif ( ! empty( $_POST['bulk'] ) ) {
			$selected = array_map( 'intval', (array) ( $_POST['selected'] ?? array() ) );
			// A list of changes is applied only after saying how many, and
			// where: no browser pop-up.
			if ( empty( $_POST['confirmed'] ) ) {
				self::back( array( 'acme_confirm' => implode( ',', $selected ) ) );
			}
			foreach ( $selected as $id ) {
				$todo[ $id ] = 'apply';
			}
		}

		$results = array();
		$saved   = array();
		$failed  = array();
		foreach ( $todo as $id => $what ) {
			$change = $changes[ $id ] ?? null;
			if ( ! $change ) {
				continue; // Already done, or no longer waiting.
			}
			$post_id = Acme_Connector_Applier::post_for( $change );

			if ( 'done' === $what ) {
				$results[] = array( 'id' => $id, 'status' => 'by_hand' );
			} elseif ( 'skip' === $what ) {
				$reason = trim( $reasons[ $id ] ?? '' );
				if ( '' === $reason ) {
					$failed[] = sprintf( __( '%s: say why it is being skipped.', 'acme-change-connector' ), $change['reference'] );
					continue;
				}
				$results[] = array( 'id' => $id, 'status' => 'skipped', 'note' => $reason );
			} elseif ( 'apply' === $what ) {
				$assessment = Acme_Connector_Applier::assess( $change, $post_id );
				// A list applies only changes that fit exactly; one at a time,
				// an editor has looked at it.
				if ( ! empty( $_POST['bulk'] ) && 'ready' !== $assessment['state'] ) {
					continue;
				}
				$row  = array_key_exists( $id, $rows ) ? $rows[ $id ] : $assessment['row'];
				$done = Acme_Connector_Applier::apply( $change, $post_id, $row );
				if ( is_wp_error( $done ) ) {
					$failed[] = $change['reference'] . ': ' . $done->get_error_message();
					continue;
				}
				$results[]          = array( 'id' => $id, 'status' => 'applied' );
				$saved[ $post_id ] = true;
			}
		}

		// Changes to one page are saved once, as one revision.
		foreach ( array_keys( $saved ) as $post_id ) {
			wp_update_post( array( 'ID' => $post_id ) );
			Acme_Connector_Sender::send( $post_id );
		}

		$args = array( 'acme_done' => count( $results ) );
		if ( $results ) {
			$reported = Acme_Connector_Client::report( $results );
			if ( is_wp_error( $reported ) ) {
				$failed[] = __( "The changes were made, but ACME Change couldn't be told: ", 'acme-change-connector' ) . $reported->get_error_message();
			}
		}
		if ( $failed ) {
			$args['acme_error'] = implode( ' ', $failed );
		}
		self::back( $args );
	}

	private static function back( array $args ) {
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ) + array( 'page' => self::PAGE ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * New content waiting to be made into a draft, and drafts made from ACME
	 * Change that haven't been published yet.
	 */
	private static function render_new( array $items ) {
		$drafts = get_posts( array(
			'post_type'      => 'any',
			'post_status'    => array( 'draft', 'pending', 'future' ),
			'meta_key'       => Acme_Connector_Creator::META,
			'posts_per_page' => 50,
		) );
		if ( ! $items && ! $drafts ) {
			return;
		}

		echo '<h2>' . esc_html__( 'New content', 'acme-change-connector' ) . '</h2>';

		if ( $items ) {
			echo '<p>' . esc_html__( 'Approved in ACME Change and ready to become a page. "Create the draft" makes a draft with every section it can fill in. Nothing is published: check it, add what\'s listed to do by hand, then publish it.', 'acme-change-connector' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'acme_connector_act' );
			echo '<input type="hidden" name="action" value="acme_connector_act">';
			echo '<table class="widefat striped"><thead><tr>';
			foreach ( array( __( 'Title', 'acme-change-connector' ), __( 'Type', 'acme-change-connector' ), __( 'Filled in', 'acme-change-connector' ), __( 'To add by hand', 'acme-change-connector' ), '' ) as $h ) {
				echo '<th scope="col">' . esc_html( $h ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $items as $item ) {
				$type    = get_post_type_object( $item['post_type'] ?? '' );
				$filled  = array_map( fn( $f ) => $f['section'] ?? '', (array) ( $item['fields'] ?? array() ) );
				$by_hand = array_map( fn( $h ) => $h['section'] ?? '', (array) ( $item['by_hand'] ?? array() ) );
				echo '<tr><td><strong>' . esc_html( $item['title'] ) . '</strong><br><a href="' . esc_url( $item['request_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $item['reference'] ) . '</a> · ' . esc_html( $item['requester'] ?? '' ) . '</td>';
				echo '<td>' . esc_html( $type ? $type->labels->singular_name : ( $item['post_type'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( $filled ? implode( ', ', $filled ) : '—' ) . '</td>';
				echo '<td>' . esc_html( $by_hand ? implode( ', ', $by_hand ) : '—' ) . '</td>';
				echo '<td style="white-space:nowrap">';
				if ( $type ) {
					echo '<button type="submit" name="act" value="create:' . esc_attr( (int) $item['id'] ) . '" class="button button-primary">' . esc_html__( 'Create the draft', 'acme-change-connector' ) . '</button>';
				} else {
					echo esc_html__( "This website doesn't have that type of page.", 'acme-change-connector' );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></form>';
		}

		if ( $drafts ) {
			echo '<h3>' . esc_html__( 'Drafts waiting to be published', 'acme-change-connector' ) . '</h3><ul style="list-style:disc;margin-left:20px">';
			foreach ( $drafts as $draft ) {
				echo '<li><a href="' . esc_url( get_edit_post_link( $draft->ID ) ) . '">' . esc_html( get_the_title( $draft ) ?: __( '(no title)', 'acme-change-connector' ) ) . '</a> · ' . esc_html( get_post_meta( $draft->ID, Acme_Connector_Creator::META_REF, true ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'ACME Change', 'acme-change-connector' ) . '</h1>';

		if ( isset( $_GET['acme_done'] ) && (int) $_GET['acme_done'] > 0 ) {
			$n = (int) $_GET['acme_done'];
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d change done, and ACME Change told.', '%d changes done, and ACME Change told.', $n, 'acme-change-connector' ), $n ) ) . '</p></div>';
		}
		if ( ! empty( $_GET['acme_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['acme_error'] ) ) ) ) . '</p></div>';
		}

		$feed = self::fetch();
		if ( is_wp_error( $feed ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $feed->get_error_message() ) . '</p></div></div>';
			return;
		}

		if ( ! empty( $_GET['acme_drafted'] ) ) {
			$drafted = (int) $_GET['acme_drafted'];
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Draft made, and ACME Change told.', 'acme-change-connector' ) . ' <a href="' . esc_url( get_edit_post_link( $drafted ) ) . '">' . esc_html__( 'Open the draft', 'acme-change-connector' ) . '</a></p></div>';
		}

		self::render_new( $feed['new_content'] ?? array() );

		$changes = $feed['changes'] ?? array();
		echo '<h2>' . esc_html__( 'Changes to pages', 'acme-change-connector' ) . '</h2>';
		if ( ! $changes ) {
			echo '<p>' . esc_html__( 'Nothing waiting. Approved changes for this website appear here.', 'acme-change-connector' ) . '</p></div>';
			return;
		}

		$assessed = array();
		foreach ( $changes as $change ) {
			$post_id                         = Acme_Connector_Applier::post_for( $change );
			$assessed[ (int) $change['id'] ] = array( $change, $post_id, Acme_Connector_Applier::assess( $change, $post_id ) );
		}
		$ready = array_keys( array_filter( $assessed, fn( $a ) => 'ready' === $a[2]['state'] ) );

		echo '<p>' . esc_html__( 'Approved changes waiting for this website. "Ready" ones fit the page exactly. "Check" ones can be made, but look first: the page may have changed since the request. "By hand" ones need making in the page editor, then marking done.', 'acme-change-connector' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'acme_connector_act' );
		echo '<input type="hidden" name="action" value="acme_connector_act">';

		// The confirm step for a list of changes.
		if ( isset( $_GET['acme_confirm'] ) ) {
			$ids   = array_intersect( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_GET['acme_confirm'] ) ) ) ), $ready );
			$pages = count( array_unique( array_map( fn( $id ) => $assessed[ $id ][1], $ids ) ) );
			if ( $ids ) {
				// Not a .notice: WordPress moves those to the top of the page,
				// out of this form.
				echo '<div class="acme-confirm"><p><strong>' . esc_html( sprintf( _n( 'Make %1$d ready change on %2$d page?', 'Make %1$d ready changes on %2$d pages?', count( $ids ), 'acme-change-connector' ), count( $ids ), $pages ) ) . '</strong> ';
				foreach ( $ids as $id ) {
					echo '<input type="hidden" name="selected[]" value="' . esc_attr( $id ) . '">';
				}
				echo '<input type="hidden" name="confirmed" value="1">';
				echo '<button type="submit" name="bulk" value="1" class="button button-primary">' . esc_html__( 'Make them', 'acme-change-connector' ) . '</button> ';
				echo '<a class="button" href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Cancel', 'acme-change-connector' ) . '</a></p></div>';
			} else {
				echo '<div class="acme-confirm"><p>' . esc_html__( 'None of the chosen changes are ready. Make "Check" changes one at a time.', 'acme-change-connector' ) . '</p></div>';
			}
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<td class="check-column"><input type="checkbox" id="acme-all" aria-label="' . esc_attr__( 'Choose every ready change', 'acme-change-connector' ) . '"></td>';
		foreach ( array( __( 'Page', 'acme-change-connector' ), __( 'Change', 'acme-change-connector' ), __( 'Now on the page', 'acme-change-connector' ), __( 'Should say', 'acme-change-connector' ), '' ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		$labels = array(
			'ready'   => __( 'Ready', 'acme-change-connector' ),
			'check'   => __( 'Check', 'acme-change-connector' ),
			'by_hand' => __( 'By hand', 'acme-change-connector' ),
		);
		$actions = array(
			'add'    => __( 'Add', 'acme-change-connector' ),
			'change' => __( 'Change', 'acme-change-connector' ),
			'delete' => __( 'Remove', 'acme-change-connector' ),
		);

		foreach ( $assessed as $id => [ $change, $post_id, $a ] ) {
			$title = $post_id ? get_the_title( $post_id ) : ( $change['page']['title'] ?? $change['page']['path'] );
			echo '<tr>';
			echo '<th scope="row" class="check-column">';
			if ( 'ready' === $a['state'] ) {
				echo '<input type="checkbox" class="acme-pick" name="selected[]" value="' . esc_attr( $id ) . '" aria-label="' . esc_attr( sprintf( __( 'Choose %s', 'acme-change-connector' ), $change['reference'] ) ) . '">';
			}
			echo '</th>';

			echo '<td><strong>' . ( $post_id ? '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</strong>';
			echo '<br><span class="description">' . esc_html( $change['page']['path'] ) . '</span>';
			echo '<br><a href="' . esc_url( $change['request_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $change['reference'] ) . '</a> · ' . esc_html( $change['requester'] ?? '' ) . '</td>';

			echo '<td>' . esc_html( ( $actions[ $change['action'] ] ?? $change['action'] ) . ': ' . ( $change['section'] ?: __( 'the page', 'acme-change-connector' ) ) );
			echo '<br><span class="acme-state acme-' . esc_attr( $a['state'] ) . '">' . esc_html( $labels[ $a['state'] ] ) . '</span>';
			if ( ! empty( $change['unconfirmed'] ) ) {
				echo '<br><span class="description">' . esc_html__( "This was reported as made, but ACME Change couldn't see it on the page. Check the page, then make the change again.", 'acme-change-connector' ) . '</span>';
			}
			if ( $a['note'] ) {
				echo '<br><span class="description">' . esc_html( $a['note'] ) . '</span>';
			}
			echo '</td>';

			echo '<td>';
			if ( $a['rows'] && in_array( $change['action'], array( 'change', 'delete' ), true ) ) {
				echo '<label class="screen-reader-text" for="acme-row-' . esc_attr( $id ) . '">' . esc_html__( 'Which entry', 'acme-change-connector' ) . '</label>';
				echo '<select id="acme-row-' . esc_attr( $id ) . '" name="row[' . esc_attr( $id ) . ']">';
				foreach ( $a['rows'] as $i => $label ) {
					echo '<option value="' . esc_attr( $i ) . '"' . selected( $a['row'], $i, false ) . '>' . esc_html( wp_trim_words( $label, 12 ) ) . '</option>';
				}
				echo '</select>';
				if ( ! empty( $change['was'] ) ) {
					echo '<p class="description">' . esc_html__( 'The requester said it says:', 'acme-change-connector' ) . ' ' . esc_html( wp_trim_words( $change['was'], 30 ) ) . '</p>';
				}
			} else {
				echo '<div style="white-space:pre-wrap">' . esc_html( $a['live'] ?: ( $change['was'] ?? '' ) ) . '</div>';
			}
			echo '</td>';

			echo '<td><div style="white-space:pre-wrap">' . esc_html( 'delete' === $change['action'] ? __( '(removed)', 'acme-change-connector' ) : Acme_Connector_Applier::describe_value( $change ) ) . '</div></td>';

			echo '<td style="white-space:nowrap">';
			if ( 'by_hand' !== $a['state'] ) {
				echo '<button type="submit" name="act" value="apply:' . esc_attr( $id ) . '" class="button button-primary">' . esc_html__( 'Make the change', 'acme-change-connector' ) . '</button> ';
			}
			echo '<button type="submit" name="act" value="done:' . esc_attr( $id ) . '" class="button">' . esc_html__( 'Mark done', 'acme-change-connector' ) . '</button>';
			echo '<details style="margin-top:6px"><summary>' . esc_html__( 'Skip', 'acme-change-connector' ) . '</summary>';
			echo '<label class="screen-reader-text" for="acme-reason-' . esc_attr( $id ) . '">' . esc_html__( 'Why', 'acme-change-connector' ) . '</label>';
			echo '<input type="text" id="acme-reason-' . esc_attr( $id ) . '" name="reason[' . esc_attr( $id ) . ']" placeholder="' . esc_attr__( 'Why', 'acme-change-connector' ) . '"> ';
			echo '<button type="submit" name="act" value="skip:' . esc_attr( $id ) . '" class="button-link">' . esc_html__( 'Skip it', 'acme-change-connector' ) . '</button></details>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		if ( $ready ) {
			echo '<p><button type="submit" name="bulk" value="1" class="button">' . esc_html__( 'Make the chosen ready changes', 'acme-change-connector' ) . '</button></p>';
		}
		echo '</form>';
		echo '<style>.acme-state{display:inline-block;margin-top:4px;padding:1px 8px;border-radius:10px;font-size:12px;background:#f0f0f1}.acme-ready{background:#d1f0e4;color:#0a5c3c}.acme-check{background:#fcf0d2;color:#7a5200}.acme-confirm{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #dba617;padding:2px 12px;margin:12px 0}</style>';
		echo "<script>document.getElementById('acme-all')?.addEventListener('change',e=>document.querySelectorAll('.acme-pick').forEach(c=>c.checked=e.target.checked));</script>";
		echo '</div>';
	}
}
