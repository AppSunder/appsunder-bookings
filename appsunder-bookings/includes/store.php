<?php
/**
 * Bookings, holidays and the rule that decides which dates are free.
 * Only one booking can run at a time, whatever the course or location.
 */

defined( 'ABSPATH' ) || exit;

function asbk_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'asbk_' . $name;
}

function asbk_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset  = $wpdb->get_charset_collate();
	$bookings = asbk_table( 'bookings' );
	$payments = asbk_table( 'payments' );
	dbDelta( "CREATE TABLE $bookings (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		course varchar(200) NOT NULL DEFAULT '',
		people smallint(5) unsigned NOT NULL DEFAULT 1,
		location varchar(200) NOT NULL DEFAULT '',
		start_date date NOT NULL,
		end_date date NOT NULL,
		first_name varchar(100) NOT NULL DEFAULT '',
		last_name varchar(100) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		phone varchar(50) NOT NULL DEFAULT '',
		customer_note text NOT NULL,
		private_note text NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'held',
		hold_until bigint(20) unsigned NOT NULL DEFAULT 0,
		total decimal(12,2) NOT NULL DEFAULT 0,
		reminded tinyint(1) NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY dates (start_date,end_date),
		KEY email (email)
	) $charset;" );
	dbDelta( "CREATE TABLE $payments (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		booking_id bigint(20) unsigned NOT NULL,
		amount decimal(12,2) NOT NULL,
		method varchar(100) NOT NULL DEFAULT '',
		ref varchar(60) DEFAULT NULL,
		settled tinyint(1) NOT NULL DEFAULT 0,
		paid_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY ref (ref),
		KEY booking_id (booking_id)
	) $charset;" );
	add_option( 'asbk_courses', array() );
	add_option( 'asbk_locations', array() );
	add_option( 'asbk_holidays', array() );
	add_option( 'asbk_settings', array() );
	if ( ! get_option( 'asbk_feed_token' ) ) {
		update_option( 'asbk_feed_token', wp_generate_password( 40, false ), false );
	}
	update_option( 'asbk_db_version', ASBK_VERSION );
}

add_action( 'init', function () {
	if ( get_option( 'asbk_db_version' ) !== ASBK_VERSION ) {
		asbk_install();
	}
	if ( ! wp_next_scheduled( 'asbk_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'asbk_daily' );
	}
} );

function asbk_setting( $key ) {
	$defaults = array(
		'window_days'   => 365,
		'notice_days'   => 1,
		'hold_minutes'  => 30,
		'reminder_days' => 7,
		'notify_email'  => get_option( 'admin_email' ),
		'accent'        => '#1f6f4a',
		'background'    => '#ffffff',
		'text'          => '#1d1d1d',
		'confirm_text'  => __( 'Thank you for your booking. We look forward to seeing you.', 'appsunder-bookings' ),
		'reminder_text' => __( 'This is a friendly reminder that your booking is coming up.', 'appsunder-bookings' ),
		'change_text'   => __( 'To change or cancel your booking, please contact us directly.', 'appsunder-bookings' ),
		'delete_data'   => 0,
	);
	$saved = (array) get_option( 'asbk_settings', array() );
	return $saved[ $key ] ?? $defaults[ $key ];
}

function asbk_courses( $active_only = false ) {
	$all = (array) get_option( 'asbk_courses', array() );
	return $active_only ? array_filter( $all, function ( $c ) { return ! empty( $c['active'] ); } ) : $all;
}

function asbk_locations( $active_only = false ) {
	$all = (array) get_option( 'asbk_locations', array() );
	return $active_only ? array_filter( $all, function ( $l ) { return ! empty( $l['active'] ); } ) : $all;
}

function asbk_statuses() {
	return array(
		'held'      => __( 'Waiting for payment', 'appsunder-bookings' ),
		'pending'   => __( 'Needs your confirmation', 'appsunder-bookings' ),
		'confirmed' => __( 'Confirmed', 'appsunder-bookings' ),
		'cancelled' => __( 'Cancelled', 'appsunder-bookings' ),
	);
}

/* ---------- Dates ---------- */

/** A real calendar date in Y-m-d form, or an empty string. */
function asbk_date( $value ) {
	$value = is_string( $value ) ? $value : '';
	$d     = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
	return $d && $d->format( 'Y-m-d' ) === $value ? $value : '';
}

function asbk_add_days( $date, $days ) {
	return ( new DateTimeImmutable( $date ) )->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
}

function asbk_today() {
	return current_datetime()->format( 'Y-m-d' );
}

/** "2 to 4 March 2027" style, using the site's language. */
function asbk_range_label( $start, $end ) {
	$tz = wp_timezone();
	$a  = new DateTimeImmutable( $start, $tz );
	$b  = new DateTimeImmutable( $end, $tz );
	if ( $start === $end ) {
		return wp_date( 'j F Y', $a->getTimestamp() );
	}
	$left = $a->format( 'Y-m' ) === $b->format( 'Y-m' ) ? 'j' : ( $a->format( 'Y' ) === $b->format( 'Y' ) ? 'j F' : 'j F Y' );
	/* translators: 1: first day, 2: last day */
	return sprintf( __( '%1$s to %2$s', 'appsunder-bookings' ), wp_date( $left, $a->getTimestamp() ), wp_date( 'j F Y', $b->getTimestamp() ) );
}

/** The holiday covering this day, or null. Yearly ones may run over New Year. */
function asbk_holiday_on( $day ) {
	foreach ( (array) get_option( 'asbk_holidays', array() ) as $h ) {
		if ( empty( $h['yearly'] ) ) {
			if ( $day >= $h['start'] && $day <= $h['end'] ) {
				return $h;
			}
			continue;
		}
		$md = substr( $day, 5 );
		$s  = substr( $h['start'], 5 );
		$e  = substr( $h['end'], 5 );
		if ( $s <= $e ? ( $md >= $s && $md <= $e ) : ( $md >= $s || $md <= $e ) ) {
			return $h;
		}
	}
	return null;
}

/** The database could not say which dates are taken, or where an order is up to. asbk_locked() turns this into an ordinary error. */
class Asbk_Dates_Unknown extends RuntimeException {}

/**
 * Bookings that take up any day in the range. A failed query looks like "nothing booked", so it is never returned as that.
 *
 * @throws Asbk_Dates_Unknown When the dates could not be read.
 */
function asbk_overlapping( $start, $end, $except = 0 ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT * FROM %i WHERE start_date <= %s AND end_date >= %s AND id <> %d
		 AND ( status IN ('pending','confirmed') OR ( status = 'held' AND hold_until > %d ) ) ORDER BY start_date",
		asbk_table( 'bookings' ), $end, $start, $except, time()
	) );
	if ( $wpdb->last_error ) {
		throw new Asbk_Dates_Unknown( 'The bookings could not be read.' );
	}
	return $rows;
}

/** Every start date a customer may pick for a course of this many days. */
function asbk_open_dates( $days ) {
	$from = asbk_add_days( asbk_today(), (int) asbk_setting( 'notice_days' ) );
	$to   = asbk_add_days( asbk_today(), (int) asbk_setting( 'window_days' ) );
	$last = asbk_add_days( $to, $days );
	$busy = array();
	foreach ( asbk_overlapping( $from, $last ) as $b ) {
		for ( $d = max( $b->start_date, $from ); $d <= min( $b->end_date, $last ); $d = asbk_add_days( $d, 1 ) ) {
			$busy[ $d ] = true;
		}
	}
	$open = array();
	$run  = 0;
	// Walk backwards, counting how many free days follow each date.
	for ( $d = $last; $d >= $from; $d = asbk_add_days( $d, -1 ) ) {
		$run = isset( $busy[ $d ] ) || asbk_holiday_on( $d ) ? 0 : $run + 1;
		if ( $run >= $days && $d <= $to ) {
			$open[] = $d;
		}
	}
	return array_reverse( $open );
}

/** Runs $fn while no other request can take a date. */
function asbk_locked( callable $fn ) {
	global $wpdb;
	static $mine = false;
	if ( $mine ) {
		return $fn();
	}
	$name = substr( 'asbk_' . md5( DB_NAME . $wpdb->prefix ), 0, 60 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 8)', $name ) ) ) {
		return new WP_Error( 'asbk_busy', __( 'The calendar is busy. Please try again in a moment.', 'appsunder-bookings' ), array( 'status' => 503 ) );
	}
	$mine = true;
	try {
		return $fn();
	} catch ( Asbk_Dates_Unknown $e ) {
		return asbk_not_saved();
	} finally {
		$mine = false;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

/* ---------- Bookings and payments ---------- */

function asbk_get( $id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', asbk_table( 'bookings' ), $id ) );
}

/** Adds a booking, or updates one when $id is given. Returns the booking id. */
function asbk_save( array $data, $id = 0 ) {
	global $wpdb;
	if ( $id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->update( asbk_table( 'bookings' ), $data, array( 'id' => $id ) );
		return false === $ok ? 0 : $id;
	}
	$data += array( 'customer_note' => '', 'private_note' => '', 'created_at' => current_time( 'mysql', true ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->insert( asbk_table( 'bookings' ), $data ) ? (int) $wpdb->insert_id : 0;
}

function asbk_payments( $booking_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE booking_id = %d ORDER BY paid_at, id', asbk_table( 'payments' ), $booking_id ) );
}

function asbk_paid( $booking_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM %i WHERE booking_id = %d', asbk_table( 'payments' ), $booking_id ) );
}

/** The payment stored for an order or refund, or null. */
function asbk_payment_for( $ref ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ref = %s', asbk_table( 'payments' ), $ref ) );
}

/** Records money in or out. True when it is stored. A repeated $ref is stored only once, so one order can never count twice. */
function asbk_add_payment( $booking_id, $amount, $method, $ref = null ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	if ( null === $ref ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (booking_id, amount, method, paid_at) VALUES (%d, %f, %s, %s)', asbk_table( 'payments' ), $booking_id, $amount, $method, $now ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (booking_id, amount, method, ref, paid_at) VALUES (%d, %f, %s, %s, %s)', asbk_table( 'payments' ), $booking_id, $amount, $method, $ref, $now ) );
	return null !== asbk_payment_for( $ref );
}

/** The message shown when the database refuses a change. */
function asbk_not_saved() {
	return new WP_Error( 'asbk_db', __( 'That could not be saved. Please try again.', 'appsunder-bookings' ), array( 'status' => 500 ) );
}

/**
 * Confirms a booking that has been paid for. Call it inside asbk_locked().
 * Returns confirmed, extra (it already was), clash (cancelled, or its dates are taken) or an error.
 */
function asbk_confirm_paid( $id ) {
	$now = asbk_get( $id );
	if ( ! $now ) {
		return asbk_not_saved();
	}
	if ( 'confirmed' === $now->status ) {
		return 'extra';
	}
	if ( 'cancelled' === $now->status ) {
		return 'clash';
	}
	try {
		$clash = asbk_overlapping( $now->start_date, $now->end_date, $id );
	} catch ( Asbk_Dates_Unknown $e ) {
		return asbk_not_saved();
	}
	if ( ! asbk_save( array( 'status' => $clash ? 'pending' : 'confirmed' ), $id ) ) {
		return asbk_not_saved();
	}
	return $clash ? 'clash' : 'confirmed';
}

/** What a customer pays now if they choose the deposit. Zero means the course has no deposit. */
function asbk_deposit( array $course ) {
	$price = (float) $course['price'];
	$value = (float) ( $course['deposit'] ?? 0 );
	$sum   = 'percent' === ( $course['deposit_type'] ?? '' ) ? round( $price * $value / 100, 2 ) : $value;
	return $sum > 0 && $sum < $price ? $sum : 0.0;
}

function asbk_people_label( $people ) {
	/* translators: %d: number of people */
	return sprintf( _n( '%d person', '%d people', $people, 'appsunder-bookings' ), $people );
}
