<?php
/**
 * Lets WordPress's own privacy tools export or erase a customer's bookings.
 */

defined( 'ABSPATH' ) || exit;

function asbk_by_email( $email ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', asbk_table( 'bookings' ), $email ) );
	return $wpdb->last_error ? new WP_Error( 'asbk_db', __( 'The bookings could not be read. Please try again.', 'appsunder-bookings' ) ) : $rows;
}

add_filter( 'wp_privacy_personal_data_exporters', function ( $list ) {
	$list['appsunder-bookings'] = array(
		'exporter_friendly_name' => __( 'Bookings', 'appsunder-bookings' ),
		'callback'               => function ( $email ) {
			$rows = asbk_by_email( $email );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$out = array();
			foreach ( $rows as $b ) {
				$data = array();
				foreach ( array( 'course', 'location', 'start_date', 'end_date', 'first_name', 'last_name', 'email', 'phone', 'customer_note', 'status', 'total' ) as $key ) {
					$data[] = array( 'name' => $key, 'value' => $b->$key );
				}
				$out[] = array( 'group_id' => 'asbk', 'group_label' => __( 'Bookings', 'appsunder-bookings' ), 'item_id' => 'booking-' . $b->id, 'data' => $data );
			}
			return array( 'data' => $out, 'done' => true );
		},
	);
	return $list;
} );

add_filter( 'wp_privacy_personal_data_erasers', function ( $list ) {
	$list['appsunder-bookings'] = array(
		'eraser_friendly_name' => __( 'Bookings', 'appsunder-bookings' ),
		'callback'             => function ( $email ) {
			$rows = asbk_by_email( $email );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$removed = 0;
			$kept    = 0;
			$failed  = 0;
			foreach ( $rows as $b ) {
				if ( $b->end_date >= asbk_today() && 'cancelled' !== $b->status ) {
					$kept++;
					continue;
				}
				$ok = asbk_save( array( 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'customer_note' => '', 'private_note' => '' ), $b->id );
				$ok ? $removed++ : $failed++;
			}
			$messages = array();
			if ( $kept ) {
				$messages[] = __( 'Upcoming bookings were kept. Cancel them first.', 'appsunder-bookings' );
			}
			if ( $failed ) {
				$messages[] = __( 'Some bookings could not be erased. Please try again.', 'appsunder-bookings' );
			}
			return array(
				'items_removed'  => $removed,
				'items_retained' => $kept + $failed,
				'messages'       => $messages,
				'done'           => true,
			);
		},
	);
	return $list;
} );
