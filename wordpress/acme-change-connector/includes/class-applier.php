<?php
/**
 * Works out how a change fits the page as it is now, and makes it.
 *
 * ACME Change says which ACF field a change goes in, by key, and what it
 * should say. This compares that with what the page says now:
 *   ready   - it fits exactly, so it can be made as it stands
 *   check   - it can be made, but what the page says now isn't what the
 *             requester saw, so an editor looks first
 *   by_hand - it can't be placed in a field (pictures, files, links to other
 *             pages), so an editor makes it and ticks it off
 */

defined( 'ABSPATH' ) || exit;

class Acme_Connector_Applier {

	/** The post a change is for, by its address on this website. */
	public static function post_for( array $change ) {
		$path = $change['page']['path'] ?? '';
		$id   = $path ? url_to_postid( home_url( $path ) ) : 0;
		if ( $id && ! empty( $change['page']['post_type'] ) && get_post_type( $id ) !== $change['page']['post_type'] ) {
			return 0;
		}
		return $id;
	}

	/**
	 * @return array{state:string, live:string, rows:array<int,string>, row:?int, note:string}
	 */
	public static function assess( array $change, $post_id ) {
		$op  = $change['operation'] ?? null;
		$out = array( 'state' => 'by_hand', 'live' => '', 'rows' => array(), 'row' => null, 'note' => '' );

		if ( ! $post_id ) {
			$out['note'] = __( "This page wasn't found on this website.", 'acme-change-connector' );
			return $out;
		}
		if ( ! $op || ! function_exists( 'get_field' ) ) {
			return $out;
		}

		$action = $change['action'] ?? '';

		if ( 'text' === $op['type'] ) {
			$live        = (string) self::value( $op, $post_id );
			$out['live'] = $live;
			$was         = self::norm( $op['was'] ?? '' );
			if ( 'change' === $action ) {
				$out['state'] = ( '' !== $was && self::norm( $live ) === $was ) ? 'ready' : 'check';
			} elseif ( 'add' === $action ) {
				$out['state'] = '' === self::norm( $live ) ? 'ready' : 'check';
				if ( 'check' === $out['state'] ) {
					$out['note'] = __( 'This field already has words. The new words go after them.', 'acme-change-connector' );
				}
			} elseif ( 'delete' === $action ) {
				$target       = self::norm( $op['was'] ?: $op['value'] );
				$out['state'] = ( '' !== $target && false !== strpos( self::norm( $live ), $target ) ) ? 'ready' : 'by_hand';
			}
			return $out;
		}

		if ( 'group' === $op['type'] ) {
			$live        = (array) self::value( $op, $post_id );
			$out['live'] = self::describe_row( $live, $op['sub'] );
			$out['state'] = 'check';
			return $out;
		}

		if ( 'repeater' === $op['type'] ) {
			$rows = self::rows( $op, $post_id );
			foreach ( $rows as $i => $row ) {
				$out['rows'][ $i ] = self::row_label( $row, $op['sub'] );
			}
			$out['live'] = implode( "\n", $out['rows'] );

			if ( 'add' === $action ) {
				$out['state'] = 'ready';
				return $out;
			}
			if ( ! $rows ) {
				$out['note'] = __( 'This section has no entries to change.', 'acme-change-connector' );
				return $out;
			}

			[ $best, $exact ] = self::match_row( $rows, $op );
			$out['row']   = $best;
			$out['state'] = $exact ? 'ready' : 'check';
			if ( ! $exact ) {
				$out['note'] = __( 'Check which entry this is.', 'acme-change-connector' );
			}
			return $out;
		}

		return $out;
	}

	/**
	 * Makes a change. $row picks the entry for changing or removing one.
	 *
	 * @return true|WP_Error
	 */
	public static function apply( array $change, $post_id, $row = null ) {
		$op = $change['operation'] ?? null;
		if ( ! $op || ! $post_id ) {
			return new WP_Error( 'acme_apply', __( "This change can't be made here: make it by hand, then mark it done.", 'acme-change-connector' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'acme_apply', __( "You can't edit this page.", 'acme-change-connector' ) );
		}

		$action = $change['action'] ?? '';

		if ( 'text' === $op['type'] ) {
			$live = (string) self::value( $op, $post_id );
			if ( 'change' === $action ) {
				$new = (string) $op['value'];
			} elseif ( 'add' === $action ) {
				$new = '' === trim( $live ) ? (string) $op['value'] : rtrim( $live ) . "\n\n" . $op['value'];
			} else {
				$target = (string) ( $op['was'] ?: $op['value'] );
				$pos    = self::find( $live, $target );
				if ( null === $pos ) {
					return new WP_Error( 'acme_apply', __( "The words to remove aren't on the page any more.", 'acme-change-connector' ) );
				}
				$new = trim( substr( $live, 0, $pos[0] ) . substr( $live, $pos[1] ) );
			}
			self::save( $op, $post_id, $new );
			return true;
		}

		if ( 'group' === $op['type'] ) {
			$live = (array) self::value( $op, $post_id );
			foreach ( $op['value'] as $key => $value ) {
				$live[ $key ] = 'delete' === $action ? '' : $value;
			}
			self::save( $op, $post_id, $live );
			return true;
		}

		if ( 'repeater' === $op['type'] ) {
			$rows = self::rows( $op, $post_id );

			if ( 'add' === $action ) {
				$rows[] = self::fill_row( array(), $op, $rows );
			} else {
				if ( null === $row || ! isset( $rows[ (int) $row ] ) ) {
					return new WP_Error( 'acme_apply', __( 'Choose which entry this change is for.', 'acme-change-connector' ) );
				}
				if ( 'delete' === $action ) {
					array_splice( $rows, (int) $row, 1 );
				} else {
					$rows[ (int) $row ] = self::fill_row( $rows[ (int) $row ], $op, $rows );
				}
			}

			self::save_rows( $op, $post_id, array_values( $rows ) );
			return true;
		}

		return new WP_Error( 'acme_apply', __( "This change can't be made here.", 'acme-change-connector' ) );
	}

	/**
	 * A field's stored value. A field inside a group is read through the
	 * group: ACF can't address a sub field on its own.
	 */
	private static function value( array $op, $post_id ) {
		if ( ! empty( $op['parent'] ) ) {
			$group = (array) get_field( $op['parent'], $post_id, false );
			return $group[ $op['key'] ] ?? null;
		}
		return get_field( $op['key'], $post_id, false );
	}

	/** Save a field, writing its whole group back when it sits in one. */
	private static function save( array $op, $post_id, $value ) {
		if ( ! empty( $op['parent'] ) ) {
			$group               = (array) get_field( $op['parent'], $post_id, false );
			$group[ $op['key'] ] = $value;
			update_field( $op['parent'], $group, $post_id );
			return;
		}
		update_field( $op['key'], $value, $post_id );
	}

	/** A repeating section's entries, keyed by sub-field key. */
	private static function rows( array $op, $post_id ) {
		if ( ! empty( $op['parent'] ) ) {
			$group = (array) get_field( $op['parent'], $post_id, false );
			$rows  = $group[ $op['key'] ] ?? array();
		} else {
			$rows = get_field( $op['key'], $post_id, false );
		}
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	private static function save_rows( array $op, $post_id, array $rows ) {
		if ( ! empty( $op['parent'] ) ) {
			// The section sits in a group: write the group back whole, by key.
			$group              = (array) get_field( $op['parent'], $post_id, false );
			$group[ $op['key'] ] = $rows;
			update_field( $op['parent'], $group, $post_id );
		} else {
			update_field( $op['key'], $rows, $post_id );
		}
	}

	private static function fill_row( array $row, array $op, array $rows ) {
		foreach ( $op['sub'] as $sub ) {
			if ( ! array_key_exists( $sub['key'], $op['value'] ) ) {
				if ( ! array_key_exists( $sub['key'], $row ) ) {
					$row[ $sub['key'] ] = 'link' === $sub['type'] ? array() : '';
				}
				continue;
			}
			$value = $op['value'][ $sub['key'] ];
			if ( 'link' === $sub['type'] ) {
				$old    = is_array( $row[ $sub['key'] ] ?? null ) ? $row[ $sub['key'] ] : array();
				$target = $old['target'] ?? self::usual_target( $rows, $sub['key'] );
				$value  = array(
					'url'    => esc_url_raw( $value['url'] ?? '' ),
					'title'  => sanitize_text_field( ( $value['title'] ?? '' ) ?: ( $old['title'] ?? '' ) ),
					'target' => $target,
				);
			}
			$row[ $sub['key'] ] = $value;
		}
		return $row;
	}

	/** New links open the way the others in the section do. */
	private static function usual_target( array $rows, $key ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row[ $key ] ?? null ) && isset( $row[ $key ]['target'] ) ) {
				return $row[ $key ]['target'];
			}
		}
		return '';
	}

	/** The entry a change most likely means, and whether that's certain. */
	private static function match_row( array $rows, array $op ) {
		$was   = self::norm( $op['was'] ?? '' );
		$first = $op['sub'][0]['key'] ?? null;
		$given = $first ? self::norm( is_array( $op['value'][ $first ] ?? null ) ? '' : (string) ( $op['value'][ $first ] ?? '' ) ) : '';

		// Exact: what the requester said is there names the entry's first part.
		foreach ( $rows as $i => $row ) {
			$label = $first ? self::norm( self::text( $row[ $first ] ?? '' ) ) : '';
			if ( '' !== $label && ( ( '' !== $was && false !== strpos( $was, $label ) ) || $label === $given ) ) {
				return array( $i, true );
			}
		}

		// Otherwise the closest.
		$best  = 0;
		$score = -1;
		foreach ( $rows as $i => $row ) {
			similar_text( self::norm( self::describe_row( $row, $op['sub'] ) ), $was ?: $given, $pct );
			if ( $pct > $score ) {
				$best  = $i;
				$score = $pct;
			}
		}
		return array( $best, false );
	}

	public static function row_label( array $row, array $subs ) {
		$first = $subs[0]['key'] ?? null;
		$label = $first ? self::text( $row[ $first ] ?? '' ) : '';
		return '' !== $label ? $label : self::describe_row( $row, $subs );
	}

	public static function describe_row( array $row, array $subs ) {
		$parts = array();
		foreach ( $subs as $sub ) {
			$text = self::text( $row[ $sub['key'] ] ?? '' );
			if ( '' !== $text ) {
				$parts[] = $sub['label'] . ': ' . $text;
			}
		}
		return implode( "\n", $parts );
	}

	/** What a change's new value says, for showing. */
	public static function describe_value( array $change ) {
		$op = $change['operation'] ?? null;
		if ( ! $op || 'text' === $op['type'] ) {
			return (string) ( $op['value'] ?? $change['text'] ?? '' );
		}
		return self::describe_row( (array) $op['value'], $op['sub'] );
	}

	private static function text( $value ) {
		if ( is_array( $value ) ) {
			return trim( (string) ( $value['url'] ?? '' ) );
		}
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	private static function norm( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
	}

	/** Where some words are, ignoring differences in spacing. */
	private static function find( $haystack, $needle ) {
		$pattern = '/' . implode( '\s+', array_map( fn( $w ) => preg_quote( $w, '/' ), preg_split( '/\s+/u', trim( $needle ) ) ) ) . '/u';
		if ( '' === trim( $needle ) || ! preg_match( $pattern, $haystack, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		return array( $m[0][1], $m[0][1] + strlen( $m[0][0] ) );
	}
}
