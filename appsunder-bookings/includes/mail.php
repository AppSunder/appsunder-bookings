<?php
/**
 * Emails, and the calendar feed for iCloud and other calendar apps.
 */

defined( 'ABSPATH' ) || exit;

function asbk_money( $amount ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
}

/** Sends one email in the shop's own email design. */
function asbk_mail( $to, $subject, $heading, array $paragraphs, $booking, $attach = false ) {
	$paid = asbk_paid( $booking->id );
	$rows = array(
		__( 'Booking', 'appsunder-bookings' )  => '#' . $booking->id,
		__( 'Course', 'appsunder-bookings' )   => $booking->course . ' (' . asbk_people_label( (int) $booking->people ) . ')',
		__( 'Location', 'appsunder-bookings' ) => $booking->location,
		__( 'Dates', 'appsunder-bookings' )    => asbk_range_label( $booking->start_date, $booking->end_date ),
		__( 'Total', 'appsunder-bookings' )    => asbk_money( $booking->total ),
		__( 'Paid', 'appsunder-bookings' )     => asbk_money( $paid ),
		__( 'Still to pay', 'appsunder-bookings' ) => asbk_money( max( 0, $booking->total - $paid ) ),
	);
	$html = '';
	foreach ( $paragraphs as $p ) {
		$html .= wpautop( make_clickable( esc_html( $p ) ) );
	}
	$html .= '<table cellpadding="6" cellspacing="0" style="width:100%;border-collapse:collapse">';
	foreach ( $rows as $label => $value ) {
		$html .= '<tr><th style="text-align:left;border-bottom:1px solid #ddd">' . esc_html( $label ) . '</th><td style="border-bottom:1px solid #ddd">' . esc_html( $value ) . '</td></tr>';
	}
	$html  .= '</table>';
	$mailer = WC()->mailer();
	$file   = '';
	if ( $attach ) {
		$file = get_temp_dir() . 'booking-' . $booking->id . '-' . wp_generate_password( 8, false ) . '.ics';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file, asbk_ics( array( asbk_ics_event( 'booking-' . $booking->id, $booking->start_date, $booking->end_date, $booking->course, $booking->location, '' ) ) ) );
	}
	$sent = $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $html ), "Content-Type: text/html\r\n", $file ? array( $file ) : array() );
	if ( $file ) {
		wp_delete_file( $file );
	}
	return $sent;
}

function asbk_mail_customer( $booking, $kind, $extra = '' ) {
	if ( ! is_email( $booking->email ) ) {
		return false;
	}
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	/* translators: %s: customer's first name */
	$hello = sprintf( __( 'Hi %s,', 'appsunder-bookings' ), $booking->first_name );
	$help  = asbk_setting( 'change_text' );
	switch ( $kind ) {
		case 'confirmed':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'Your booking with %s is confirmed', 'appsunder-bookings' ), $site ), __( 'Your booking is confirmed', 'appsunder-bookings' ), array( $hello, asbk_setting( 'confirm_text' ), $help ), $booking, true );
		case 'paid':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'We have received your payment, %s', 'appsunder-bookings' ), $site ), __( 'Thank you for your payment', 'appsunder-bookings' ), array( $hello, __( 'We have received your payment. Here is where your booking stands now.', 'appsunder-bookings' ), $help ), $booking );
		case 'changed':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'Your booking with %s has changed', 'appsunder-bookings' ), $site ), __( 'Your booking has changed', 'appsunder-bookings' ), array( $hello, __( 'Here are your updated booking details.', 'appsunder-bookings' ), $help ), $booking, true );
		case 'cancelled':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'Your booking with %s is cancelled', 'appsunder-bookings' ), $site ), __( 'Your booking is cancelled', 'appsunder-bookings' ), array( $hello, __( 'Your booking has been cancelled. If you have any questions, please contact us directly.', 'appsunder-bookings' ) ), $booking );
		case 'reminder':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'Reminder: your booking with %s', 'appsunder-bookings' ), $site ), __( 'Your booking is coming up', 'appsunder-bookings' ), array( $hello, asbk_setting( 'reminder_text' ), $help ), $booking );
		case 'balance':
			/* translators: %s: site name */
			return asbk_mail( $booking->email, sprintf( __( 'Balance due for your booking with %s', 'appsunder-bookings' ), $site ), __( 'Pay the rest of your booking', 'appsunder-bookings' ), array( $hello, __( 'You can pay the rest of your booking online here:', 'appsunder-bookings' ), $extra, $help ), $booking );
	}
	return false;
}

function asbk_mail_owner( $booking, $subject, $message ) {
	$who  = trim( $booking->first_name . ' ' . $booking->last_name );
	$text = array( $message, $who . "\n" . $booking->email . "\n" . $booking->phone );
	if ( '' !== $booking->customer_note ) {
		/* translators: %s: the customer's note */
		$text[] = sprintf( __( 'Their note: %s', 'appsunder-bookings' ), $booking->customer_note );
	}
	$text[] = admin_url( 'admin.php?page=asbk&booking=' . $booking->id );
	return asbk_mail( asbk_setting( 'notify_email' ), $subject, $subject, $text, $booking );
}

add_action( 'asbk_daily', function () {
	global $wpdb;
	$days = (int) asbk_setting( 'reminder_days' );
	if ( $days < 1 || ! function_exists( 'WC' ) ) {
		return;
	}
	// A window, not one exact day, so a missed run still sends its reminders.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$due = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'confirmed' AND reminded = 0 AND start_date > %s AND start_date <= %s", asbk_table( 'bookings' ), asbk_today(), asbk_add_days( asbk_today(), $days ) ) );
	foreach ( $due as $b ) {
		if ( asbk_mail_customer( $b, 'reminder' ) ) {
			asbk_save( array( 'reminded' => 1 ), $b->id );
		}
	}
} );

/* ---------- Calendar feed ---------- */

function asbk_feed_url() {
	return add_query_arg( 'asbk_calendar', get_option( 'asbk_feed_token' ), home_url( '/' ) );
}

function asbk_ics_text( $text ) {
	return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '' ), $text );
}

/** Calendar lines may be at most 75 bytes, so longer ones continue on the next line. */
function asbk_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 73 ) {
		$cut   = mb_strcut( $line, 0, 73, 'UTF-8' );
		$out  .= $cut . "\r\n ";
		$line  = substr( $line, strlen( $cut ) );
	}
	return $out . $line;
}

function asbk_ics_event( $uid, $start, $end, $title, $where, $notes ) {
	$lines = array(
		'BEGIN:VEVENT',
		'UID:' . $uid . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART;VALUE=DATE:' . str_replace( '-', '', $start ),
		'DTEND;VALUE=DATE:' . str_replace( '-', '', asbk_add_days( $end, 1 ) ),
		'SUMMARY:' . asbk_ics_text( $title ),
	);
	if ( '' !== $where ) {
		$lines[] = 'LOCATION:' . asbk_ics_text( $where );
	}
	if ( '' !== $notes ) {
		$lines[] = 'DESCRIPTION:' . asbk_ics_text( $notes );
	}
	$lines[] = 'END:VEVENT';
	return implode( "\r\n", array_map( 'asbk_ics_fold', $lines ) );
}

function asbk_ics( array $events ) {
	return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//AppSunder//Bookings//EN\r\nCALSCALE:GREGORIAN\r\n"
		. asbk_ics_fold( 'X-WR-CALNAME:' . asbk_ics_text( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . "\r\n"
		. implode( "\r\n", $events ) . ( $events ? "\r\n" : '' ) . "END:VCALENDAR\r\n";
}

function asbk_feed() {
	global $wpdb;
	$events = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ('confirmed','pending') AND end_date >= %s ORDER BY start_date", asbk_table( 'bookings' ), asbk_add_days( asbk_today(), -365 ) ) );
	foreach ( $rows as $b ) {
		$owed  = max( 0, $b->total - asbk_paid( $b->id ) );
		$title = trim( $b->first_name . ' ' . $b->last_name ) . ', ' . $b->course . ( 'pending' === $b->status ? ' (' . __( 'not confirmed', 'appsunder-bookings' ) . ')' : '' );
		$notes = implode( "\n", array_filter( array(
			asbk_people_label( (int) $b->people ),
			$b->phone,
			$b->email,
			/* translators: %s: amount of money */
			sprintf( __( 'Still to pay: %s', 'appsunder-bookings' ), asbk_money( $owed ) ),
			$b->customer_note,
		) ) );
		$events[] = asbk_ics_event( 'booking-' . $b->id, $b->start_date, $b->end_date, $title, $b->location, $notes );
	}
	$year = (int) substr( asbk_today(), 0, 4 );
	foreach ( (array) get_option( 'asbk_holidays', array() ) as $id => $h ) {
		$title = '' !== $h['label'] ? $h['label'] : __( 'Holiday', 'appsunder-bookings' );
		if ( empty( $h['yearly'] ) ) {
			$events[] = asbk_ics_event( 'holiday-' . $id, $h['start'], $h['end'], $title, '', '' );
			continue;
		}
		$wraps = substr( $h['start'], 5 ) > substr( $h['end'], 5 );
		for ( $y = $year - ( $wraps ? 1 : 0 ); $y <= $year + 1; $y++ ) {
			$s = asbk_real_day( $y, substr( $h['start'], 5 ) );
			$e = asbk_real_day( $wraps ? $y + 1 : $y, substr( $h['end'], 5 ) );
			$events[] = asbk_ics_event( 'holiday-' . $id . '-' . $y, $s, $e, $title, '', '' );
		}
	}
	return asbk_ics( $events );
}

/** 29 February becomes 28 February in years that do not have it. */
function asbk_real_day( $year, $month_day ) {
	return asbk_date( "$year-$month_day" ) ?: "$year-02-28";
}

add_action( 'init', function () {
	// The long secret in the address is the key, since calendar apps cannot sign in.
	// phpcs:ignore WordPress.Security.NonceVerification
	$given = isset( $_GET['asbk_calendar'] ) && is_string( $_GET['asbk_calendar'] ) ? sanitize_text_field( wp_unslash( $_GET['asbk_calendar'] ) ) : '';
	if ( '' === $given ) {
		return;
	}
	$token = (string) get_option( 'asbk_feed_token' );
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( '' === $token || ! hash_equals( $token, $given ) ) {
		status_header( 404 );
		exit;
	}
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: inline; filename="bookings.ics"' );
	echo asbk_feed(); // phpcs:ignore WordPress.Security.EscapeOutput -- plain calendar text, escaped by asbk_ics_text().
	exit;
}, 20 );
