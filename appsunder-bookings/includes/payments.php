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
	// Square and others ask for a whole address on the payment page when the country is missing.
	$order->set_billing_country( WC()->countries->get_base_country() );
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

/**
 * Whether an order has one of these statuses right now. Read straight from the database, because another request may
 * have changed the order while this one waited for the lock. Call it inside asbk_locked().
 *
 * @throws Asbk_Dates_Unknown When the order could not be read.
 */
function asbk_order_is( $order_id, array $statuses ) {
	global $wpdb;
	$own = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$status = $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE id = %d', $own ? 'status' : 'post_status', $own ? $wpdb->prefix . 'wc_orders' : $wpdb->posts, $order_id ) );
	if ( $wpdb->last_error ) {
		throw new Asbk_Dates_Unknown( 'The order could not be read.' );
	}
	return in_array( preg_replace( '/^wc-/', '', (string) $status ), $statuses, true );
}

/** The calendar was busy or the database refused a change: do this step again in a few minutes. */
function asbk_retry( $step, $order_id ) {
	if ( as_schedule_single_action( time() + 2 * MINUTE_IN_SECONDS, 'asbk_retry_' . $step, array( $order_id ), 'appsunder-bookings' ) ) {
		return;
	}
	$booking = asbk_order_booking( wc_get_order( $order_id ) );
	if ( $booking ) {
		/* translators: %d: order number */
		asbk_mail_owner( $booking, __( 'Booking needs your attention', 'appsunder-bookings' ), sprintf( __( 'Order #%d changed, but this booking could not be updated. Please check the order and set the booking yourself.', 'appsunder-bookings' ), $order_id ) );
	}
}
add_action( 'asbk_retry_asbk_order_paid', 'asbk_order_paid' );
add_action( 'asbk_retry_asbk_order_waiting', 'asbk_order_waiting' );
add_action( 'asbk_retry_asbk_order_cancelled', 'asbk_order_cancelled' );
add_action( 'asbk_retry_asbk_order_failed', 'asbk_order_failed' );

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
	$ref    = 'order:' . $order->get_id();
	$stored = asbk_add_payment( $booking->id, (float) $order->get_total(), $order->get_payment_method_title(), $ref );
	$result = ! $stored ? asbk_not_saved() : asbk_locked( function () use ( $booking, $ref ) {
		global $wpdb;
		$payment = asbk_payment_for( $ref );
		if ( ! $payment ) {
			return asbk_not_saved();
		}
		if ( $payment->settled ) {
			return 'done';
		}
		// Both changes or neither, so a retry starts from the same place and sends the right emails.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$result = asbk_confirm_paid( $booking->id );
		if ( ! is_wp_error( $result ) && ( ! $wpdb->update( asbk_table( 'payments' ), array( 'settled' => 1 ), array( 'id' => $payment->id ) ) || false === $wpdb->query( 'COMMIT' ) ) ) {
			$result = asbk_not_saved();
		}
		if ( is_wp_error( $result ) ) {
			$wpdb->query( 'ROLLBACK' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $result;
	} );
	if ( is_wp_error( $result ) ) {
		asbk_retry( 'asbk_order_paid', $order_id );
		return;
	}
	if ( 'done' === $result ) {
		return;
	}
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
add_filter( 'woocommerce_email_enabled_cancelled_order', 'asbk_quiet_shop_email', 10, 2 );
add_filter( 'woocommerce_email_enabled_customer_cancelled_order', 'asbk_quiet_shop_email', 10, 2 );
add_action( 'woocommerce_payment_complete', 'asbk_order_paid' );
add_action( 'woocommerce_order_status_processing', 'asbk_order_paid' );
add_action( 'woocommerce_order_status_completed', 'asbk_order_paid' );

/** The customer chose a slow method such as bank transfer: keep their dates until the owner decides. */
function asbk_order_waiting( $order_id ) {
	$order   = wc_get_order( $order_id );
	$booking = asbk_order_booking( $order );
	if ( ! $booking ) {
		return;
	}
	$waiting = 'cod' === $order->get_payment_method() ? array( 'on-hold', 'processing' ) : array( 'on-hold' );
	$result  = asbk_locked( function () use ( $booking, $order_id, $waiting ) {
		// The order may have moved on since.
		if ( ! asbk_order_is( $order_id, $waiting ) ) {
			return 'done';
		}
		$now = asbk_get( $booking->id );
		if ( ! $now || 'held' !== $now->status ) {
			return 'done';
		}
		// The time limit may have passed and someone else may have the dates by now.
		$clash = asbk_overlapping( $now->start_date, $now->end_date, $now->id );
		if ( ! asbk_save( array( 'status' => $clash ? 'cancelled' : 'pending' ), $now->id ) ) {
			return asbk_not_saved();
		}
		return $clash ? 'clash' : 'pending';
	} );
	if ( is_wp_error( $result ) ) {
		asbk_retry( 'asbk_order_waiting', $order_id );
	} elseif ( 'pending' === $result ) {
		asbk_mail_owner( asbk_get( $booking->id ), __( 'Booking waiting for payment', 'appsunder-bookings' ), __( 'A customer has booked and will pay another way. Their dates are kept until you confirm or cancel the booking.', 'appsunder-bookings' ) );
	} elseif ( 'clash' === $result ) {
		asbk_mail_owner( asbk_get( $booking->id ), __( 'Booking needs your attention', 'appsunder-bookings' ), __( 'A customer has booked and will pay another way, but someone else took the dates first. This booking was cancelled. Please contact them to agree on new dates.', 'appsunder-bookings' ) );
	}
}
add_action( 'woocommerce_order_status_on-hold', 'asbk_order_waiting' );

function asbk_order_cancelled( $order_id ) {
	$order   = wc_get_order( $order_id );
	$booking = asbk_order_booking( $order );
	if ( ! $booking ) {
		return;
	}
	$result = asbk_locked( function () use ( $booking, $order_id ) {
		if ( ! asbk_order_is( $order_id, array( 'cancelled' ) ) ) {
			return true;
		}
		$now = asbk_get( $booking->id );
		if ( $now && 'held' === $now->status && ! asbk_save( array( 'status' => 'cancelled' ), $now->id ) ) {
			return asbk_not_saved();
		}
		return true;
	} );
	if ( is_wp_error( $result ) ) {
		asbk_retry( 'asbk_order_cancelled', $order_id );
	}
}
add_action( 'woocommerce_order_status_cancelled', 'asbk_order_cancelled' );

/**
 * A slow payment did not go through. The customer gets the usual time limit to try again, then the dates open up.
 * A declined card leaves the booking held, so its own time limit already does this.
 */
function asbk_order_failed( $order_id ) {
	$order   = wc_get_order( $order_id );
	$booking = asbk_order_booking( $order );
	if ( ! $booking ) {
		return;
	}
	$result = asbk_locked( function () use ( $booking, $order_id ) {
		global $wpdb;
		if ( ! asbk_order_is( $order_id, array( 'failed' ) ) ) {
			return 'done';
		}
		$now  = asbk_get( $booking->id );
		$paid = asbk_paid( $booking->id );
		if ( ! $now || $wpdb->last_error ) {
			return asbk_not_saved();
		}
		if ( 'pending' !== $now->status || $paid > 0 ) {
			return 'done';
		}
		return asbk_save( array( 'status' => 'held', 'hold_until' => time() + 60 * (int) asbk_setting( 'hold_minutes' ) ), $now->id ) ? 'freed' : asbk_not_saved();
	} );
	if ( is_wp_error( $result ) ) {
		asbk_retry( 'asbk_order_failed', $order_id );
	} elseif ( 'freed' === $result ) {
		asbk_mail_owner( asbk_get( $booking->id ), __( 'Booking payment failed', 'appsunder-bookings' ), __( 'The payment for this booking did not go through. Its dates will open again soon unless the customer pays or you confirm the booking.', 'appsunder-bookings' ) );
	}
}
add_action( 'woocommerce_order_status_failed', 'asbk_order_failed' );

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
	$ok = true === asbk_locked( function () use ( $booking ) {
		$now = asbk_get( $booking->id );
		if ( $now && in_array( $now->status, array( 'confirmed', 'pending' ), true ) ) {
			return true;
		}
		if ( ! $now || 'held' !== $now->status || asbk_overlapping( $now->start_date, $now->end_date, $now->id ) ) {
			return false;
		}
		return (bool) asbk_save( array( 'hold_until' => time() + 60 * (int) asbk_setting( 'hold_minutes' ) ), $now->id );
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
		'status'     => array( 'pending', 'failed', 'on-hold' ),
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
