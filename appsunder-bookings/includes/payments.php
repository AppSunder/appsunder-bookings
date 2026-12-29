<?php
/**
 * WooCommerce side: creating orders, and keeping bookings in step with payments.
 */

defined( 'ABSPATH' ) || exit;

/** Creates an unpaid order for part or all of a booking. */
function asbk_order( $booking, $amount, $label ) {
	$order = wc_create_order( array( 'status' => 'pending', 'created_via' => 'appsunder-bookings' ) );
	if ( is_wp_error( $order ) ) {
		return $order;
	}
	$order->set_billing_first_name( $booking->first_name );
	$order->set_billing_last_name( $booking->last_name );
	$order->set_billing_email( $booking->email );
	$order->set_billing_phone( $booking->phone );
	$fee = new WC_Order_Item_Fee();
	$fee->set_name( sprintf( '%s: %s (%s), %s, %s', $label, $booking->course, asbk_people_label( (int) $booking->people ), $booking->location, asbk_range_label( $booking->start_date, $booking->end_date ) ) );
	$fee->set_tax_status( 'none' );
	$fee->set_amount( (string) $amount );
	$fee->set_total( (string) $amount );
	$order->add_item( $fee );
	$order->update_meta_data( '_asbk_booking', $booking->id );
	$order->calculate_totals( false );
	$order->save();
	return $order;
}

function asbk_order_booking( $order ) {
	$id = $order ? (int) $order->get_meta( '_asbk_booking' ) : 0;
	return $id ? asbk_get( $id ) : null;
}

/** Money has arrived for an order. Safe to call more than once. */
function asbk_order_paid( $order_id ) {
	$order   = wc_get_order( $order_id );
	$booking = asbk_order_booking( $order );
	if ( ! $booking ) {
		return;
	}
	// Cash on delivery shows as "processing" before anyone has paid.
	if ( 'cod' === $order->get_payment_method() && ! $order->has_status( 'completed' ) ) {
		asbk_order_waiting( $order_id );
		return;
	}
	if ( ! asbk_add_payment( $booking->id, (float) $order->get_total(), $order->get_payment_method_title(), 'order:' . $order->get_id() ) ) {
		return;
	}
	$result = asbk_locked( function () use ( $booking ) {
		$now = asbk_get( $booking->id );
		if ( 'cancelled' === $now->status || asbk_overlapping( $now->start_date, $now->end_date, $now->id ) ) {
			if ( 'cancelled' !== $now->status ) {
				asbk_save( array( 'status' => 'pending' ), $now->id );
			}
			return 'clash';
		}
		if ( 'confirmed' === $now->status ) {
			return 'extra';
		}
		asbk_save( array( 'status' => 'confirmed' ), $now->id );
		return 'confirmed';
	} );
	$booking = asbk_get( $booking->id );
	if ( 'confirmed' === $result ) {
		asbk_mail_customer( $booking, 'confirmed' );
		asbk_mail_owner( $booking, __( 'New booking', 'appsunder-bookings' ), __( 'You have a new confirmed booking.', 'appsunder-bookings' ) );
	} elseif ( 'extra' === $result ) {
		asbk_mail_customer( $booking, 'paid' );
		asbk_mail_owner( $booking, __( 'Booking payment received', 'appsunder-bookings' ), __( 'A customer has made a payment on their booking.', 'appsunder-bookings' ) );
	} else {
		asbk_mail_owner( $booking, __( 'Booking needs your attention', 'appsunder-bookings' ), __( 'A customer has paid, but the booking could not be confirmed because it was cancelled or its dates are taken. Please contact them to agree on new dates or refund them.', 'appsunder-bookings' ) );
	}
}
/** This plugin sends its own emails for a paid booking, so the shop's "order complete" ones are not needed too. */
function asbk_quiet_shop_email( $enabled, $order ) {
	return $order instanceof WC_Order && $order->get_meta( '_asbk_booking' ) ? false : $enabled;
}
add_filter( 'woocommerce_email_enabled_customer_completed_order', 'asbk_quiet_shop_email', 10, 2 );
add_filter( 'woocommerce_email_enabled_new_order', 'asbk_quiet_shop_email', 10, 2 );
add_action( 'woocommerce_payment_complete', 'asbk_order_paid' );
add_action( 'woocommerce_order_status_processing', 'asbk_order_paid' );
add_action( 'woocommerce_order_status_completed', 'asbk_order_paid' );

/** The customer chose a slow method such as bank transfer: keep their dates until the owner decides. */
function asbk_order_waiting( $order_id ) {
	$booking = asbk_order_booking( wc_get_order( $order_id ) );
	if ( ! $booking || 'held' !== $booking->status ) {
		return;
	}
	asbk_save( array( 'status' => 'pending' ), $booking->id );
	asbk_mail_owner( asbk_get( $booking->id ), __( 'Booking waiting for payment', 'appsunder-bookings' ), __( 'A customer has booked and will pay another way. Their dates are kept until you confirm or cancel the booking.', 'appsunder-bookings' ) );
}
add_action( 'woocommerce_order_status_on-hold', 'asbk_order_waiting' );

add_action( 'woocommerce_order_status_cancelled', function ( $order_id ) {
	$booking = asbk_order_booking( wc_get_order( $order_id ) );
	if ( $booking && 'held' === $booking->status ) {
		asbk_save( array( 'status' => 'cancelled' ), $booking->id );
	}
} );

add_action( 'woocommerce_order_refunded', function ( $order_id, $refund_id ) {
	$booking = asbk_order_booking( wc_get_order( $order_id ) );
	$refund  = wc_get_order( $refund_id );
	if ( $booking && $refund ) {
		asbk_add_payment( $booking->id, -1 * (float) $refund->get_amount(), __( 'Refund', 'appsunder-bookings' ), 'refund:' . $refund_id );
	}
}, 10, 2 );

/** Just before payment: if the time limit has passed, take the dates again or stop the payment. */
add_action( 'woocommerce_before_pay_action', function ( $order ) {
	$booking = asbk_order_booking( $order );
	if ( ! $booking || in_array( $booking->status, array( 'confirmed', 'pending' ), true ) ) {
		return;
	}
	$ok = 'held' === $booking->status && true === asbk_locked( function () use ( $booking ) {
		if ( asbk_overlapping( $booking->start_date, $booking->end_date, $booking->id ) ) {
			return false;
		}
		asbk_save( array( 'hold_until' => time() + 60 * (int) asbk_setting( 'hold_minutes' ) ), $booking->id );
		return true;
	} );
	if ( ! $ok ) {
		wc_add_notice( __( 'Sorry, these dates are no longer available. You have not been charged. Please choose new dates.', 'appsunder-bookings' ), 'error' );
	}
} );

add_action( 'woocommerce_before_thankyou', function ( $order_id ) {
	$booking = asbk_order_booking( wc_get_order( $order_id ) );
	if ( ! $booking ) {
		return;
	}
	$text = 'confirmed' === $booking->status
		? __( 'Your booking is confirmed for %s. We have emailed you the details.', 'appsunder-bookings' ) // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
		: __( 'We have your booking for %s and will be in touch to confirm it.', 'appsunder-bookings' ); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
	echo '<p class="asbk-thanks"><strong>' . esc_html( sprintf( $text, asbk_range_label( $booking->start_date, $booking->end_date ) ) ) . '</strong></p>';
} );

/** Closes payment links that are no longer right, so nobody pays twice. */
function asbk_close_unpaid_orders( $booking_id ) {
	$orders = wc_get_orders( array(
		'limit'      => -1,
		'status'     => array( 'pending', 'failed' ),
		'meta_key'   => '_asbk_booking', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value' => $booking_id, // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	foreach ( $orders as $order ) {
		$order->update_status( 'cancelled', __( 'Replaced or no longer needed for this booking.', 'appsunder-bookings' ) );
	}
}

/**
 * Some page builders split the checkout page into blocks that each print the whole payment form,
 * which breaks card fields. Payment and thank-you pages for bookings use WooCommerce's own single form.
 */
add_filter( 'the_content', function ( $content ) {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$order_id = absint( get_query_var( 'order-pay' ) ) ?: absint( get_query_var( 'order-received' ) );
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order || ! $order->get_meta( '_asbk_booking' ) ) {
		return $content;
	}
	wp_enqueue_style( 'asbk', plugins_url( 'assets/booking.css', ASBK_FILE ), array(), ASBK_VERSION );
	return '<div class="asbk-checkout">[woocommerce_checkout]</div>';
}, 1 );

/** A booking order has no products, so its "Subtotal: 0.00" line would only confuse people. */
add_filter( 'woocommerce_get_order_item_totals', function ( $rows, $order ) {
	if ( $order->get_meta( '_asbk_booking' ) ) {
		unset( $rows['cart_subtotal'] );
	}
	return $rows;
}, 10, 2 );
