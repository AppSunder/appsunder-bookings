<?php
/**
 * The owner's screens: bookings, holidays, courses, locations and settings.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Bookings', 'appsunder-bookings' ), __( 'Bookings', 'appsunder-bookings' ), ASBK_CAP, 'asbk', 'asbk_page_bookings', 'dashicons-calendar-alt', 26 );
	add_submenu_page( 'asbk', __( 'Bookings', 'appsunder-bookings' ), __( 'All bookings', 'appsunder-bookings' ), ASBK_CAP, 'asbk', 'asbk_page_bookings' );
	add_submenu_page( 'asbk', __( 'Holidays', 'appsunder-bookings' ), __( 'Holidays', 'appsunder-bookings' ), ASBK_CAP, 'asbk-holidays', 'asbk_page_holidays' );
	add_submenu_page( 'asbk', __( 'Courses', 'appsunder-bookings' ), __( 'Courses', 'appsunder-bookings' ), ASBK_CAP, 'asbk-courses', 'asbk_page_courses' );
	add_submenu_page( 'asbk', __( 'Locations', 'appsunder-bookings' ), __( 'Locations', 'appsunder-bookings' ), ASBK_CAP, 'asbk-locations', 'asbk_page_locations' );
	add_submenu_page( 'asbk', __( 'Settings', 'appsunder-bookings' ), __( 'Settings', 'appsunder-bookings' ), ASBK_CAP, 'asbk-settings', 'asbk_page_settings' );
} );

add_action( 'admin_head', function () {
	if ( false === strpos( (string) ( get_current_screen()->id ?? '' ), 'asbk' ) ) {
		return;
	}
	echo '<style>.asbk-box{background:#fff;border:1px solid #c3c4c7;padding:4px 20px 16px;max-width:900px;margin:16px 0}.asbk-row{display:flex;flex-wrap:wrap;gap:12px 20px;align-items:end}.asbk-row label{display:block;font-weight:600}.asbk-row input:not([type=radio]):not([type=checkbox]){display:block;margin-top:4px;max-width:100%}.asbk-box textarea{width:100%}.asbk-owes{color:#b32d2e;font-weight:600}@media(max-width:782px){.asbk-scroll{overflow-x:auto}}</style>';
} );

/* ---------- Small helpers ---------- */

/** One posted value, unslashed. Each caller cleans it for its own type, and the nonce is checked before any is used. */
function asbk_in( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? trim( wp_unslash( $_POST[ $key ] ) ) : '';
}

function asbk_form_open( $do, $id = 0 ) {
	// nosemgrep: echoed-request -- esc_url(), esc_attr() and (int) make every value safe.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="asbk"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
	wp_nonce_field( 'asbk_' . $do . '_' . $id );
}

/** A form with only a button, for one-click actions. */
function asbk_button( $do, $id, $label, $confirm = '', $class = 'button' ) {
	echo '<div style="display:inline-block;margin:0 6px 6px 0">';
	asbk_form_open( $do, $id );
	echo '<button class="' . esc_attr( $class ) . '"' . ( $confirm ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>' . esc_html( $label ) . '</button></form></div>';
}

function asbk_field( $name, $label, $value, $type = 'text', $extra = '' ) {
	echo '<label>' . esc_html( $label ) . '<input name="' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '" ' . $extra . '></label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $extra is always a fixed string from this file.
}

function asbk_back( $page, $message, $error = false, $args = array() ) {
	set_transient( 'asbk_msg_' . get_current_user_id(), array( $message, $error ), 60 );
	wp_safe_redirect( add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) ) );
	exit;
}

function asbk_head( $title ) {
	echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
	$key = 'asbk_msg_' . get_current_user_id();
	$msg = get_transient( $key );
	if ( $msg ) {
		delete_transient( $key );
		echo '<div class="notice notice-' . ( $msg[1] ? 'error' : 'success' ) . '"><p>' . esc_html( $msg[0] ) . '</p></div>';
	}
}

/** Saves one item in a list option, giving new items the next free number. */
function asbk_put( $option, $id, array $item ) {
	$all = (array) get_option( $option, array() );
	$id  = $id && isset( $all[ $id ] ) ? $id : ( $all ? max( array_keys( $all ) ) + 1 : 1 );
	$all[ $id ] = $item;
	update_option( $option, $all );
}

/* ---------- Saving ---------- */

add_action( 'admin_post_asbk', function () {
	$do = sanitize_key( asbk_in( 'do' ) );
	$id = absint( asbk_in( 'id' ) );
	if ( ! current_user_can( ASBK_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'appsunder-bookings' ), 403 );
	}
	check_admin_referer( 'asbk_' . $do . '_' . $id );
	$actions = array( 'booking', 'status', 'payment', 'balance', 'holiday', 'holiday_delete', 'course', 'location', 'settings', 'token' );
	if ( in_array( $do, $actions, true ) ) {
		call_user_func( 'asbk_do_' . $do, $id );
	}
	asbk_back( 'asbk', __( 'Nothing was changed.', 'appsunder-bookings' ), true );
} );

function asbk_do_booking( $id ) {
	$data = array(
		'course'       => sanitize_text_field( asbk_in( 'course' ) ),
		'people'       => max( 1, absint( asbk_in( 'people' ) ) ),
		'location'     => sanitize_text_field( asbk_in( 'location' ) ),
		'start_date'   => asbk_date( asbk_in( 'start_date' ) ),
		'end_date'     => asbk_date( asbk_in( 'end_date' ) ),
		'first_name'   => sanitize_text_field( asbk_in( 'first_name' ) ),
		'last_name'    => sanitize_text_field( asbk_in( 'last_name' ) ),
		'email'        => sanitize_email( asbk_in( 'email' ) ),
		'phone'        => sanitize_text_field( asbk_in( 'phone' ) ),
		'private_note' => sanitize_textarea_field( asbk_in( 'private_note' ) ),
		'total'        => max( 0, (float) asbk_in( 'total' ) ),
	);
	$args  = $id ? array( 'booking' => $id ) : array( 'booking' => 'new' );
	$retry = function ( $message ) use ( $data, $args ) {
		set_transient( 'asbk_retry_' . get_current_user_id(), $data, 300 );
		asbk_back( 'asbk', $message, true, $args );
	};
	if ( ! $data['start_date'] || ! $data['end_date'] || $data['end_date'] < $data['start_date'] ) {
		$retry( __( 'Please check the dates. The last day must be on or after the first day.', 'appsunder-bookings' ) );
	}
	if ( '' === $data['course'] || '' === $data['first_name'] ) {
		$retry( __( 'Please enter a course and a first name.', 'appsunder-bookings' ) );
	}
	$saved = asbk_locked( function () use ( $data, $id ) {
		$old = $id ? asbk_get( $id ) : null;
		if ( $id && ! $old ) {
			return new WP_Error( 'gone', __( 'That booking no longer exists.', 'appsunder-bookings' ) );
		}
		$moved  = ! $old || $old->start_date !== $data['start_date'] || $old->end_date !== $data['end_date'];
		$active = ! $old || 'cancelled' !== $old->status;
		if ( $active && $moved ) {
			$clash = asbk_overlapping( $data['start_date'], $data['end_date'], $id );
			if ( $clash ) {
				/* translators: 1: booking number, 2: dates */
				return new WP_Error( 'clash', sprintf( __( 'Those dates overlap booking #%1$d (%2$s).', 'appsunder-bookings' ), $clash[0]->id, asbk_range_label( $clash[0]->start_date, $clash[0]->end_date ) ) );
			}
			for ( $d = $data['start_date']; '1' !== asbk_in( 'ignore_holiday' ) && $d <= $data['end_date']; $d = asbk_add_days( $d, 1 ) ) {
				if ( asbk_holiday_on( $d ) ) {
					return new WP_Error( 'holiday', __( 'Those dates fall in a holiday. Tick "Allow during a holiday" to book them anyway.', 'appsunder-bookings' ) );
				}
			}
		}
		if ( ! $old ) {
			$data['status'] = 'confirmed';
		} elseif ( $moved ) {
			$data['reminded'] = 0;
		}
		return asbk_save( $data, $id ) ?: asbk_not_saved();
	} );
	if ( is_wp_error( $saved ) ) {
		$retry( $saved->get_error_message() );
	}
	$told = false;
	if ( '1' === asbk_in( 'tell' ) ) {
		$told = asbk_mail_customer( asbk_get( $saved ), $id ? 'changed' : 'confirmed' );
	}
	asbk_back( 'asbk', $told ? __( 'Booking saved and the customer emailed.', 'appsunder-bookings' ) : __( 'Booking saved.', 'appsunder-bookings' ), false, array( 'booking' => $saved ) );
}

function asbk_do_status( $id ) {
	$to   = asbk_in( 'to' );
	$args = array( 'booking' => $id );
	$ok   = asbk_locked( function () use ( $to, $id ) {
		$booking = asbk_get( $id );
		if ( ! $booking || ! in_array( $to, array( 'confirmed', 'cancelled' ), true ) || $to === $booking->status ) {
			return new WP_Error( 'same', __( 'Nothing was changed.', 'appsunder-bookings' ) );
		}
		if ( 'confirmed' === $to && asbk_overlapping( $booking->start_date, $booking->end_date, $id ) ) {
			return new WP_Error( 'clash', __( 'Another booking has these dates. Change the dates first.', 'appsunder-bookings' ) );
		}
		return asbk_save( array( 'status' => $to ), $id ) ?: asbk_not_saved();
	} );
	if ( is_wp_error( $ok ) ) {
		asbk_back( 'asbk', $ok->get_error_message(), true, $args );
	}
	if ( 'cancelled' === $to ) {
		asbk_close_unpaid_orders( $id );
	}
	$told = '1' === asbk_in( 'tell' ) && asbk_mail_customer( asbk_get( $id ), $to );
	$text = 'cancelled' === $to ? __( 'Booking cancelled. Any refund has to be made separately.', 'appsunder-bookings' ) : __( 'Booking confirmed.', 'appsunder-bookings' );
	asbk_back( 'asbk', $text . ' ' . ( $told ? __( 'The customer was emailed.', 'appsunder-bookings' ) : __( 'No email was sent.', 'appsunder-bookings' ) ), false, $args );
}

function asbk_do_payment( $id ) {
	$booking = asbk_get( $id );
	$amount  = round( (float) asbk_in( 'amount' ), 2 );
	if ( ! $booking || 0.0 === $amount ) {
		asbk_back( 'asbk', __( 'Please enter an amount.', 'appsunder-bookings' ), true, array( 'booking' => $id ) );
	}
	$method = sanitize_text_field( asbk_in( 'method' ) ) ?: __( 'Recorded by hand', 'appsunder-bookings' );
	$result = asbk_locked( function () use ( $id, $amount, $method ) {
		if ( ! asbk_add_payment( $id, $amount, $method ) ) {
			return asbk_not_saved();
		}
		$result = 'recorded';
		if ( $amount > 0 && 'held' === asbk_get( $id )->status ) {
			// Money has arrived, so the dates must not be given away when the time limit passes.
			$result = asbk_confirm_paid( $id );
			$result = is_wp_error( $result ) ? 'unsure' : $result;
		}
		if ( 'held' !== asbk_get( $id )->status ) {
			asbk_close_unpaid_orders( $id );
		}
		return $result;
	} );
	if ( is_wp_error( $result ) ) {
		asbk_back( 'asbk', $result->get_error_message(), true, array( 'booking' => $id ) );
	}
	$text = array(
		'recorded'  => __( 'Payment recorded.', 'appsunder-bookings' ),
		'confirmed' => __( 'Payment recorded and booking confirmed. No email was sent.', 'appsunder-bookings' ),
		'clash'     => __( 'Payment recorded, but another booking has these dates. Change the dates first.', 'appsunder-bookings' ),
		'unsure'    => __( 'Payment recorded, but the booking could not be confirmed. Please confirm it below.', 'appsunder-bookings' ),
	);
	asbk_back( 'asbk', $text[ $result ] ?? $text['recorded'], in_array( $result, array( 'clash', 'unsure' ), true ), array( 'booking' => $id ) );
}

function asbk_do_balance( $id ) {
	$args  = array( 'booking' => $id );
	$order = asbk_locked( function () use ( $id ) {
		$booking = asbk_get( $id );
		$paid    = asbk_paid( $id );
		if ( $GLOBALS['wpdb']->last_error ) {
			return asbk_not_saved();
		}
		$owed = $booking ? round( $booking->total - $paid, 2 ) : 0;
		if ( $owed <= 0 || ! in_array( $booking->status, array( 'confirmed', 'pending' ), true ) ) {
			return new WP_Error( 'paid', __( 'There is nothing left to pay on this booking.', 'appsunder-bookings' ) );
		}
		asbk_close_unpaid_orders( $id );
		return asbk_order( $booking, $owed, $paid > 0 ? __( 'Balance', 'appsunder-bookings' ) : __( 'Full payment', 'appsunder-bookings' ) );
	} );
	if ( is_wp_error( $order ) ) {
		asbk_back( 'asbk', $order->get_error_message(), true, $args );
	}
	$sent = asbk_mail_customer( asbk_get( $id ), 'balance', $order->get_checkout_payment_url() );
	asbk_back( 'asbk', $sent ? __( 'Payment link emailed to the customer.', 'appsunder-bookings' ) : __( 'The payment link could not be emailed.', 'appsunder-bookings' ), ! $sent, $args );
}

function asbk_do_holiday( $id ) {
	$h = array(
		'label'  => sanitize_text_field( asbk_in( 'label' ) ),
		'start'  => asbk_date( asbk_in( 'start' ) ),
		'end'    => asbk_date( asbk_in( 'end' ) ) ?: asbk_date( asbk_in( 'start' ) ),
		'yearly' => '1' === asbk_in( 'yearly' ),
	);
	if ( ! $h['start'] || $h['end'] < $h['start'] ) {
		asbk_back( 'asbk-holidays', __( 'Please check the dates. The last day must be on or after the first day.', 'appsunder-bookings' ), true );
	}
	if ( $h['yearly'] && $h['end'] >= asbk_add_days( $h['start'], 365 ) ) {
		asbk_back( 'asbk-holidays', __( 'A holiday that repeats every year must be shorter than a year.', 'appsunder-bookings' ), true );
	}
	asbk_put( 'asbk_holidays', $id, $h );
	try {
		$booked = asbk_overlapping( asbk_today(), asbk_add_days( asbk_today(), 1100 ) );
	} catch ( Asbk_Dates_Unknown $e ) {
		asbk_back( 'asbk-holidays', __( 'Holiday saved, but bookings could not be checked. Please make sure none fall on these days.', 'appsunder-bookings' ), true );
	}
	$hit = array();
	foreach ( $booked as $b ) {
		for ( $d = $b->start_date; $d <= $b->end_date; $d = asbk_add_days( $d, 1 ) ) {
			if ( asbk_holiday_on( $d ) ) {
				$hit[] = '#' . $b->id;
				break;
			}
		}
	}
	/* translators: %s: list of booking numbers */
	asbk_back( 'asbk-holidays', $hit ? sprintf( __( 'Holiday saved. These bookings fall in a holiday and have not been cancelled: %s', 'appsunder-bookings' ), implode( ', ', $hit ) ) : __( 'Holiday saved.', 'appsunder-bookings' ), (bool) $hit );
}

function asbk_do_holiday_delete( $id ) {
	$all = (array) get_option( 'asbk_holidays', array() );
	unset( $all[ $id ] );
	update_option( 'asbk_holidays', $all );
	asbk_back( 'asbk-holidays', __( 'Holiday removed. Those dates can be booked again.', 'appsunder-bookings' ) );
}

function asbk_do_course( $id ) {
	$type = asbk_in( 'deposit_type' );
	$c    = array(
		'name'         => sanitize_text_field( asbk_in( 'name' ) ),
		'people'       => min( 999, max( 1, absint( asbk_in( 'people' ) ) ) ),
		'days'         => min( 60, max( 1, absint( asbk_in( 'days' ) ) ) ),
		'price'        => round( max( 0, (float) asbk_in( 'price' ) ), 2 ),
		'deposit_type' => in_array( $type, array( 'percent', 'amount' ), true ) ? $type : 'none',
		'deposit'      => 'none' === $type ? 0 : round( max( 0, (float) asbk_in( 'deposit' ) ), 2 ),
		'description'  => wp_kses( asbk_in( 'description' ), array( 'b' => array(), 'strong' => array(), 'em' => array() ) ),
		'active'       => '1' === asbk_in( 'active' ),
	);
	if ( '' === $c['name'] || $c['price'] <= 0 ) {
		asbk_back( 'asbk-courses', __( 'Please enter a name and a price.', 'appsunder-bookings' ), true );
	}
	if ( 'none' !== $c['deposit_type'] && ! asbk_deposit( $c ) ) {
		asbk_back( 'asbk-courses', __( 'The deposit must be more than zero and less than the full price.', 'appsunder-bookings' ), true );
	}
	asbk_put( 'asbk_courses', $id, $c );
	asbk_back( 'asbk-courses', __( 'Course saved. Bookings already made keep their old price.', 'appsunder-bookings' ) );
}

function asbk_do_location( $id ) {
	$name = sanitize_text_field( asbk_in( 'name' ) );
	if ( '' === $name ) {
		asbk_back( 'asbk-locations', __( 'Please enter a name.', 'appsunder-bookings' ), true );
	}
	asbk_put( 'asbk_locations', $id, array( 'name' => $name, 'active' => '1' === asbk_in( 'active' ) ) );
	asbk_back( 'asbk-locations', __( 'Location saved.', 'appsunder-bookings' ) );
}

function asbk_do_settings() {
	$s = array(
		'window_days'   => min( 1095, max( 1, absint( asbk_in( 'window_days' ) ) ) ),
		'notice_days'   => min( 365, absint( asbk_in( 'notice_days' ) ) ),
		'hold_minutes'  => min( 1440, max( 10, absint( asbk_in( 'hold_minutes' ) ) ) ),
		'reminder_days' => min( 90, absint( asbk_in( 'reminder_days' ) ) ),
		'confirm_text'  => sanitize_textarea_field( asbk_in( 'confirm_text' ) ),
		'reminder_text' => sanitize_textarea_field( asbk_in( 'reminder_text' ) ),
		'change_text'   => sanitize_textarea_field( asbk_in( 'change_text' ) ),
		'delete_data'   => (int) ( '1' === asbk_in( 'delete_data' ) ),
		'notify_email'  => sanitize_email( asbk_in( 'notify_email' ) ) ?: get_option( 'admin_email' ),
	);
	foreach ( array( 'accent', 'background', 'text' ) as $key ) {
		$s[ $key ] = sanitize_hex_color( asbk_in( $key ) ) ?: asbk_setting( $key );
	}
	update_option( 'asbk_settings', $s );
	asbk_back( 'asbk-settings', __( 'Settings saved.', 'appsunder-bookings' ) );
}

function asbk_do_token() {
	update_option( 'asbk_feed_token', wp_generate_password( 40, false ), false );
	asbk_back( 'asbk-settings', __( 'New calendar link made. The old link has stopped working, so subscribe again with the new one.', 'appsunder-bookings' ) );
}

/* ---------- Screens ---------- */

function asbk_page_bookings() {
	// phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show.
	$which = isset( $_GET['booking'] ) ? sanitize_key( wp_unslash( $_GET['booking'] ) ) : '';
	if ( '' !== $which ) {
		asbk_page_booking( 'new' === $which ? null : asbk_get( absint( $which ) ), 'new' === $which );
		return;
	}
	global $wpdb;
	// phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show.
	$view = isset( $_GET['view'] ) && 'past' === $_GET['view'] ? 'past' : 'upcoming';
	$url  = admin_url( 'admin.php?page=asbk' );
	asbk_head( __( 'Bookings', 'appsunder-bookings' ) );
	echo '<p><a class="button button-primary" href="' . esc_url( $url . '&booking=new' ) . '">' . esc_html__( 'Add a booking', 'appsunder-bookings' ) . '</a></p>';
	echo '<ul class="subsubsub"><li><a href="' . esc_url( $url ) . '"' . ( 'upcoming' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'Upcoming', 'appsunder-bookings' ) . '</a> | </li><li><a href="' . esc_url( $url . '&view=past' ) . '"' . ( 'past' === $view ? ' class="current"' : '' ) . '>' . esc_html__( 'Past and cancelled', 'appsunder-bookings' ) . '</a></li></ul><div class="clear"></div>';
	$rows = 'past' === $view
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE end_date < %s OR status = 'cancelled' OR ( status = 'held' AND hold_until <= %d ) ORDER BY start_date DESC LIMIT 500", asbk_table( 'bookings' ), asbk_today(), time() ) )
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE end_date >= %s AND ( status IN ('confirmed','pending') OR ( status = 'held' AND hold_until > %d ) ) ORDER BY start_date LIMIT 500", asbk_table( 'bookings' ), asbk_today(), time() ) );
	echo '<div class="asbk-scroll"><table class="widefat striped"><thead><tr>';
	foreach ( array( __( 'Dates', 'appsunder-bookings' ), __( 'Customer', 'appsunder-bookings' ), __( 'Course', 'appsunder-bookings' ), __( 'Location', 'appsunder-bookings' ), __( 'Status', 'appsunder-bookings' ), __( 'Total', 'appsunder-bookings' ), __( 'Paid', 'appsunder-bookings' ), __( 'Still to pay', 'appsunder-bookings' ) ) as $h ) {
		echo '<th>' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="8">' . esc_html__( 'No bookings here.', 'appsunder-bookings' ) . '</td></tr>';
	}
	foreach ( $rows as $b ) {
		$paid = asbk_paid( $b->id );
		$owed = 'cancelled' === $b->status ? 0 : max( 0, $b->total - $paid );
		echo '<tr><td><a href="' . esc_url( $url . '&booking=' . $b->id ) . '"><strong>' . esc_html( asbk_range_label( $b->start_date, $b->end_date ) ) . '</strong></a></td><td>' . esc_html( trim( $b->first_name . ' ' . $b->last_name ) ) . '<br>' . esc_html( $b->phone ) . '</td><td>' . esc_html( $b->course . ' (' . asbk_people_label( (int) $b->people ) . ')' ) . '</td><td>' . esc_html( $b->location ) . '</td><td>' . esc_html( asbk_statuses()[ $b->status ] ?? $b->status ) . '</td><td>' . esc_html( asbk_money( $b->total ) ) . '</td><td>' . esc_html( asbk_money( $paid ) ) . '</td><td' . ( $owed > 0 ? ' class="asbk-owes"' : '' ) . '>' . esc_html( asbk_money( $owed ) ) . '</td></tr>';
	}
	echo '</tbody></table></div></div>';
}

function asbk_page_booking( $b, $new ) {
	$url = admin_url( 'admin.php?page=asbk' );
	/* translators: %d: booking number */
	asbk_head( $new ? __( 'Add a booking', 'appsunder-bookings' ) : ( $b ? sprintf( __( 'Booking #%d', 'appsunder-bookings' ), $b->id ) : __( 'Booking not found', 'appsunder-bookings' ) ) );
	echo '<p><a href="' . esc_url( $url ) . '">&larr; ' . esc_html__( 'All bookings', 'appsunder-bookings' ) . '</a></p>';
	if ( ! $new && ! $b ) {
		echo '</div>';
		return;
	}
	$v = $b ? (array) $b : array( 'course' => '', 'people' => 1, 'location' => '', 'start_date' => '', 'end_date' => '', 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'private_note' => '', 'total' => '' );
	$key   = 'asbk_retry_' . get_current_user_id();
	$retry = get_transient( $key );
	if ( $retry ) {
		delete_transient( $key );
		$v = array_merge( $v, $retry );
	}
	$id = $b ? (int) $b->id : 0;

	if ( $b ) {
		$paid = asbk_paid( $id );
		$owed = max( 0, $b->total - $paid );
		echo '<div class="asbk-box"><h2>' . esc_html( asbk_statuses()[ $b->status ] ?? $b->status ) . '</h2>';
		if ( '' !== $b->customer_note ) {
			echo '<p><strong>' . esc_html__( 'Their note:', 'appsunder-bookings' ) . '</strong> ' . nl2br( esc_html( $b->customer_note ) ) . '</p>';
		}
		foreach ( array( 'confirmed' => __( 'Confirm booking', 'appsunder-bookings' ), 'cancelled' => __( 'Cancel booking', 'appsunder-bookings' ) ) as $to => $label ) {
			if ( $to === $b->status ) {
				continue;
			}
			asbk_form_open( 'status', $id );
			echo '<p><input type="hidden" name="to" value="' . esc_attr( $to ) . '"><button class="button">' . esc_html( $label ) . '</button> <label><input type="checkbox" name="tell" value="1" checked> ' . esc_html__( 'Email the customer', 'appsunder-bookings' ) . '</label></p></form>';
		}
		echo '</div><div class="asbk-box"><h2>' . esc_html__( 'Payments', 'appsunder-bookings' ) . '</h2><p>';
		/* translators: 1: total, 2: amount paid, 3: amount owing */
		echo esc_html( sprintf( __( 'Total %1$s, paid %2$s, still to pay %3$s.', 'appsunder-bookings' ), asbk_money( $b->total ), asbk_money( $paid ), asbk_money( $owed ) ) ) . '</p><ul>';
		foreach ( asbk_payments( $id ) as $p ) {
			echo '<li>' . esc_html( get_date_from_gmt( $p->paid_at, 'j F Y' ) . ': ' . asbk_money( $p->amount ) . ', ' . $p->method . ( $p->ref ? ' (' . str_replace( ':', ' #', $p->ref ) . ')' : '' ) ) . '</li>';
		}
		echo '</ul>';
		if ( $owed > 0 && in_array( $b->status, array( 'confirmed', 'pending' ), true ) ) {
			/* translators: %s: amount of money */
			asbk_button( 'balance', $id, sprintf( __( 'Email a link to pay %s', 'appsunder-bookings' ), asbk_money( $owed ) ) );
		}
		asbk_form_open( 'payment', $id );
		echo '<div class="asbk-row">';
		asbk_field( 'amount', __( 'Record cash or bank payment', 'appsunder-bookings' ), '', 'number', 'step="0.01" required' );
		asbk_field( 'method', __( 'How they paid', 'appsunder-bookings' ), '' );
		echo '<button class="button">' . esc_html__( 'Record payment', 'appsunder-bookings' ) . '</button></div><p class="description">' . esc_html__( 'Use a minus amount for money you gave back by hand.', 'appsunder-bookings' ) . '</p></form></div>';
	}

	echo '<div class="asbk-box"><h2>' . esc_html__( 'Details', 'appsunder-bookings' ) . '</h2>';
	asbk_form_open( 'booking', $id );
	echo '<div class="asbk-row">';
	asbk_field( 'start_date', __( 'First day', 'appsunder-bookings' ), $v['start_date'], 'date', 'required' );
	asbk_field( 'end_date', __( 'Last day', 'appsunder-bookings' ), $v['end_date'], 'date', 'required' );
	echo '<label><input type="checkbox" name="ignore_holiday" value="1"> ' . esc_html__( 'Allow during a holiday', 'appsunder-bookings' ) . '</label></div><p></p><div class="asbk-row">';
	asbk_field( 'course', __( 'Course', 'appsunder-bookings' ), $v['course'], 'text', 'list="asbk-c" size="30" required' );
	asbk_field( 'people', __( 'People', 'appsunder-bookings' ), $v['people'], 'number', 'min="1"' );
	asbk_field( 'location', __( 'Location', 'appsunder-bookings' ), $v['location'], 'text', 'list="asbk-l" size="24"' );
	asbk_field( 'total', __( 'Total price', 'appsunder-bookings' ), $v['total'], 'number', 'step="0.01" min="0" required' );
	echo '</div><p></p><div class="asbk-row">';
	asbk_field( 'first_name', __( 'First name', 'appsunder-bookings' ), $v['first_name'], 'text', 'required' );
	asbk_field( 'last_name', __( 'Last name', 'appsunder-bookings' ), $v['last_name'] );
	asbk_field( 'email', __( 'Email', 'appsunder-bookings' ), $v['email'], 'email', 'size="30"' );
	asbk_field( 'phone', __( 'Phone', 'appsunder-bookings' ), $v['phone'], 'tel' );
	// nosemgrep: echoed-request -- esc_textarea() and esc_html__() escape every value.
	echo '</div><p><label><strong>' . esc_html__( 'Private note (only you see this)', 'appsunder-bookings' ) . '</strong><textarea name="private_note" rows="3">' . esc_textarea( $v['private_note'] ) . '</textarea></label></p>';
	foreach ( array( 'c' => asbk_courses(), 'l' => asbk_locations() ) as $list => $items ) {
		echo '<datalist id="asbk-' . esc_attr( $list ) . '">';
		foreach ( $items as $item ) {
			echo '<option value="' . esc_attr( $item['name'] ) . '">';
		}
		echo '</datalist>';
	}
	echo '<p><button class="button button-primary">' . esc_html__( 'Save booking', 'appsunder-bookings' ) . '</button> <label><input type="checkbox" name="tell" value="1"> ' . esc_html__( 'Email the customer these details', 'appsunder-bookings' ) . '</label></p></form></div></div>';
}

function asbk_page_holidays() {
	$all = (array) get_option( 'asbk_holidays', array() );
	// phpcs:ignore WordPress.Security.NonceVerification -- only chooses what to show.
	$edit = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
	$h    = $all[ $edit ] ?? array( 'label' => '', 'start' => '', 'end' => '', 'yearly' => false );
	asbk_head( __( 'Holidays', 'appsunder-bookings' ) );
	echo '<p>' . esc_html__( 'Nobody can book any location on these days.', 'appsunder-bookings' ) . '</p><div class="asbk-box"><h2>' . esc_html( isset( $all[ $edit ] ) ? __( 'Change holiday', 'appsunder-bookings' ) : __( 'Add a holiday', 'appsunder-bookings' ) ) . '</h2>';
	asbk_form_open( 'holiday', isset( $all[ $edit ] ) ? $edit : 0 );
	echo '<div class="asbk-row">';
	asbk_field( 'label', __( 'Name (only you see this)', 'appsunder-bookings' ), $h['label'] );
	asbk_field( 'start', __( 'First day', 'appsunder-bookings' ), $h['start'], 'date', 'required' );
	asbk_field( 'end', __( 'Last day', 'appsunder-bookings' ), $h['end'], 'date' );
	echo '<label><input type="checkbox" name="yearly" value="1" ' . checked( ! empty( $h['yearly'] ), true, false ) . '> ' . esc_html__( 'Repeat every year', 'appsunder-bookings' ) . '</label><button class="button button-primary">' . esc_html__( 'Save holiday', 'appsunder-bookings' ) . '</button></div><p class="description">' . esc_html__( 'Leave the last day empty to block one day.', 'appsunder-bookings' ) . '</p></form></div>';
	uasort( $all, function ( $a, $b ) { return strcmp( ( $a['yearly'] ? '0' . substr( $a['start'], 5 ) : '1' . $a['start'] ), ( $b['yearly'] ? '0' . substr( $b['start'], 5 ) : '1' . $b['start'] ) ); } );
	echo '<div class="asbk-scroll"><table class="widefat striped" style="max-width:900px"><tbody>';
	foreach ( $all as $id => $x ) {
		$past  = empty( $x['yearly'] ) && $x['end'] < asbk_today();
		$dates = empty( $x['yearly'] ) ? asbk_range_label( $x['start'], $x['end'] ) : preg_replace( '/ \d{4}/', '', asbk_range_label( $x['start'], $x['end'] ) ) . ', ' . __( 'every year', 'appsunder-bookings' );
		echo '<tr' . ( $past ? ' style="opacity:.6"' : '' ) . '><td><strong>' . esc_html( $x['label'] ) . '</strong></td><td>' . esc_html( $dates . ( $past ? ' (' . __( 'past', 'appsunder-bookings' ) . ')' : '' ) ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'admin.php?page=asbk-holidays&edit=' . $id ) ) . '">' . esc_html__( 'Change', 'appsunder-bookings' ) . '</a> ';
		asbk_button( 'holiday_delete', $id, __( 'Remove', 'appsunder-bookings' ), __( 'Remove this holiday? Those dates can then be booked.', 'appsunder-bookings' ) );
		echo '</td></tr>';
	}
	echo '</tbody></table></div></div>';
}

function asbk_page_courses() {
	asbk_head( __( 'Courses', 'appsunder-bookings' ) );
	$blank = array( 'name' => '', 'people' => 1, 'days' => 1, 'price' => '', 'deposit_type' => 'none', 'deposit' => '', 'description' => '', 'active' => true );
	foreach ( asbk_courses() + array( 0 => $blank ) as $id => $c ) {
		echo '<div class="asbk-box"><h2>' . esc_html( $id ? $c['name'] : __( 'Add a course', 'appsunder-bookings' ) ) . '</h2>';
		asbk_form_open( 'course', $id );
		echo '<div class="asbk-row">';
		asbk_field( 'name', __( 'Name', 'appsunder-bookings' ), $c['name'], 'text', 'size="32" required' );
		asbk_field( 'days', __( 'Days', 'appsunder-bookings' ), $c['days'], 'number', 'min="1" max="60"' );
		asbk_field( 'people', __( 'People', 'appsunder-bookings' ), $c['people'], 'number', 'min="1"' );
		asbk_field( 'price', __( 'Price for the whole booking', 'appsunder-bookings' ), $c['price'], 'number', 'step="0.01" min="0.01" required' );
		echo '</div><p><strong>' . esc_html__( 'Deposit', 'appsunder-bookings' ) . '</strong><br>';
		foreach ( array( 'none' => __( 'Full payment only', 'appsunder-bookings' ), 'percent' => __( 'Percentage', 'appsunder-bookings' ), 'amount' => __( 'Fixed amount', 'appsunder-bookings' ) ) as $k => $label ) {
			echo '<label style="margin-right:16px"><input type="radio" name="deposit_type" value="' . esc_attr( $k ) . '" ' . checked( $c['deposit_type'], $k, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '<input type="number" step="0.01" min="0" name="deposit" aria-label="' . esc_attr__( 'Deposit size', 'appsunder-bookings' ) . '" value="' . esc_attr( $c['deposit'] ? $c['deposit'] : '' ) . '"></p><p><label><strong>' . esc_html__( 'Description', 'appsunder-bookings' ) . '</strong><textarea name="description" rows="5">' . esc_textarea( $c['description'] ) . '</textarea></label></p><p><label><input type="checkbox" name="active" value="1" ' . checked( ! empty( $c['active'] ), true, false ) . '> ' . esc_html__( 'Customers can book this', 'appsunder-bookings' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Save course', 'appsunder-bookings' ) . '</button></form></div>';
	}
	echo '</div>';
}

function asbk_page_locations() {
	asbk_head( __( 'Locations', 'appsunder-bookings' ) );
	foreach ( asbk_locations() + array( 0 => array( 'name' => '', 'active' => true ) ) as $id => $l ) {
		echo '<div class="asbk-box" style="padding-top:16px">';
		asbk_form_open( 'location', $id );
		echo '<div class="asbk-row">';
		asbk_field( 'name', $id ? __( 'Name', 'appsunder-bookings' ) : __( 'Add a location', 'appsunder-bookings' ), $l['name'], 'text', 'size="32" required' );
		echo '<label><input type="checkbox" name="active" value="1" ' . checked( ! empty( $l['active'] ), true, false ) . '> ' . esc_html__( 'Customers can book here', 'appsunder-bookings' ) . '</label><button class="button button-primary">' . esc_html__( 'Save location', 'appsunder-bookings' ) . '</button></div></form></div>';
	}
	echo '</div>';
}

function asbk_page_settings() {
	asbk_head( __( 'Booking settings', 'appsunder-bookings' ) );
	$feed = asbk_feed_url();
	echo '<div class="asbk-box"><h2>' . esc_html__( 'Your calendar', 'appsunder-bookings' ) . '</h2><p>' . esc_html__( 'Subscribe once and your bookings and holidays show in your own calendar. Your calendar app decides how often it checks for changes.', 'appsunder-bookings' ) . '</p><p><a class="button button-primary" href="' . esc_url( preg_replace( '#^https?://#', 'webcal://', $feed ), array( 'webcal' ) ) . '">' . esc_html__( 'Add to iPhone or Mac calendar', 'appsunder-bookings' ) . '</a></p><p><label>' . esc_html__( 'Link for other calendars:', 'appsunder-bookings' ) . '<input class="large-text code" readonly value="' . esc_attr( $feed ) . '" onclick="this.select()"></label></p><p class="description">' . esc_html__( 'Keep this link private. Anyone who has it can see your customers\' names and contact details.', 'appsunder-bookings' ) . '</p>';
	asbk_button( 'token', 0, __( 'Make a new link', 'appsunder-bookings' ), __( 'The old link will stop working. Continue?', 'appsunder-bookings' ) );
	echo '</div><div class="asbk-box"><h2>' . esc_html__( 'Booking form', 'appsunder-bookings' ) . '</h2><p>' . esc_html__( 'Put this on any page:', 'appsunder-bookings' ) . ' <code>[asbk_booking]</code></p>';
	asbk_form_open( 'settings' );
	echo '<div class="asbk-row">';
	asbk_field( 'notice_days', __( 'Days of notice you need', 'appsunder-bookings' ), asbk_setting( 'notice_days' ), 'number', 'min="0" max="365"' );
	asbk_field( 'window_days', __( 'How many days ahead people can book', 'appsunder-bookings' ), asbk_setting( 'window_days' ), 'number', 'min="1" max="1095"' );
	asbk_field( 'hold_minutes', __( 'Minutes to keep dates while someone pays', 'appsunder-bookings' ), asbk_setting( 'hold_minutes' ), 'number', 'min="10" max="1440"' );
	echo '</div><p></p><div class="asbk-row">';
	asbk_field( 'accent', __( 'Button colour', 'appsunder-bookings' ), asbk_setting( 'accent' ), 'color' );
	asbk_field( 'background', __( 'Background colour', 'appsunder-bookings' ), asbk_setting( 'background' ), 'color' );
	asbk_field( 'text', __( 'Text colour', 'appsunder-bookings' ), asbk_setting( 'text' ), 'color' );
	echo '</div><h2>' . esc_html__( 'Emails', 'appsunder-bookings' ) . '</h2><div class="asbk-row">';
	asbk_field( 'notify_email', __( 'Send new bookings to', 'appsunder-bookings' ), asbk_setting( 'notify_email' ), 'email', 'size="34"' );
	asbk_field( 'reminder_days', __( 'Days before to remind customers (0 for never)', 'appsunder-bookings' ), asbk_setting( 'reminder_days' ), 'number', 'min="0" max="90"' );
	echo '</div>';
	foreach ( array( 'confirm_text' => __( 'Confirmation message', 'appsunder-bookings' ), 'reminder_text' => __( 'Reminder message', 'appsunder-bookings' ), 'change_text' => __( 'How to change or cancel', 'appsunder-bookings' ) ) as $key => $label ) {
		echo '<p><label><strong>' . esc_html( $label ) . '</strong><textarea name="' . esc_attr( $key ) . '" rows="3">' . esc_textarea( asbk_setting( $key ) ) . '</textarea></label></p>';
	}
	echo '<p><label><input type="checkbox" name="delete_data" value="1" ' . checked( asbk_setting( 'delete_data' ), 1, false ) . '> ' . esc_html__( 'Delete all bookings and settings if this plugin is deleted', 'appsunder-bookings' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Save settings', 'appsunder-bookings' ) . '</button></form></div></div>';
}
