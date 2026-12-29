<?php
// Rule checks. Run on a throwaway site only: wp eval-file test.php. Restores the options it changes.
global $wpdb; $fail = 0; $n = 0;
$ok = function ( $what, $pass ) use ( &$fail, &$n ) { $n++; if ( ! $pass ) { $fail++; echo "FAIL $what\n"; } };
$keep = array(); foreach ( array( 'asbk_courses', 'asbk_locations', 'asbk_holidays', 'asbk_settings' ) as $o ) { $keep[ $o ] = get_option( $o ); }
$first_id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . asbk_table( 'bookings' ) );
// Puts everything back, even if a check crashes.
register_shutdown_function( function () use ( $keep, $first_id, &$break ) {
	global $wpdb; $break = '';
	$orders = function ( $id ) { return wc_get_orders( array( 'limit' => -1, 'meta_key' => '_asbk_booking', 'meta_value' => $id ) ); };
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . asbk_table( 'bookings' ) . " WHERE id > $first_id" ) as $id ) { foreach ( $orders( $id ) as $o ) { $o->delete( true ); } $wpdb->delete( asbk_table( 'payments' ), array( 'booking_id' => $id ) ); $wpdb->delete( asbk_table( 'bookings' ), array( 'id' => $id ) ); }
	foreach ( $keep as $o => $v ) { update_option( $o, $v ); }
} );
$mails = array(); add_filter( 'pre_wp_mail', function ( $r, $a ) use ( &$mails ) { $mails[] = $a; return true; }, 99, 2 );
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
update_option( 'asbk_settings', array( 'notify_email' => 'owner@example.com' ) );
update_option( 'asbk_courses', array( 1 => array( 'name' => 'Three day', 'people' => 2, 'days' => 3, 'price' => 1000, 'deposit_type' => 'percent', 'deposit' => 25, 'description' => '', 'active' => true ), 2 => array( 'name' => 'Off', 'people' => 1, 'days' => 1, 'price' => 5, 'deposit_type' => 'none', 'deposit' => 0, 'description' => '', 'active' => false ) ) );
update_option( 'asbk_locations', array( 1 => array( 'name' => 'North', 'active' => true ), 2 => array( 'name' => 'South', 'active' => true ) ) );
$t = asbk_today(); $D = function ( $x ) use ( $t ) { return asbk_add_days( $t, $x ); };
$wpdb->query( 'DELETE FROM ' . asbk_table( 'bookings' ) . " WHERE email LIKE '%@example.com'" );
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%asbk\\_try\\_%'" ); wp_cache_flush(); // Earlier runs count towards the limit on repeated tries.

// Dates.
$ok( 'bad date', '' === asbk_date( '2027-02-30' ) && '' === asbk_date( "2027-01-01'" ) && '2028-02-29' === asbk_date( '2028-02-29' ) );
update_option( 'asbk_holidays', array( 1 => array( 'label' => 'Feb', 'start' => '2024-02-01', 'end' => '2024-02-29', 'yearly' => true ), 2 => array( 'label' => 'NY', 'start' => '2024-12-20', 'end' => '2025-01-10', 'yearly' => true ), 3 => array( 'label' => 'Once', 'start' => '2030-05-01', 'end' => '2030-05-02', 'yearly' => false ) ) );
$ok( 'feb covers 28 and 29, not 1 March', asbk_holiday_on( '2027-02-28' ) && asbk_holiday_on( '2028-02-29' ) && ! asbk_holiday_on( '2027-03-01' ) );
$ok( 'over new year', asbk_holiday_on( '2030-12-25' ) && asbk_holiday_on( '2031-01-10' ) && ! asbk_holiday_on( '2031-01-11' ) );
$ok( 'one-off only once', asbk_holiday_on( '2030-05-02' ) && ! asbk_holiday_on( '2031-05-02' ) );
$ok( 'feed has 28 Feb end in short years', false !== strpos( asbk_feed(), 'DTEND;VALUE=DATE:20270301' ) );
update_option( 'asbk_holidays', array( 1 => array( 'label' => 'x', 'start' => $D( 20 ), 'end' => $D( 21 ), 'yearly' => false ) ) );
$open = asbk_open_dates( 3 );
$ok( 'course may not run into a holiday', ! in_array( $D( 18 ), $open, true ) && in_array( $D( 17 ), $open, true ) && ! in_array( $D( 21 ), $open, true ) && in_array( $D( 22 ), $open, true ) );
$ok( 'today and past closed', ! in_array( $t, $open, true ) && $open[0] === $D( 1 ) );

// Booking through the public address.
$post = function ( $x = array() ) use ( $D ) { $r = new WP_REST_Request( 'POST', '/asbk/v1/book' ); $r->set_header( 'Content-Type', 'application/json' ); $r->set_body( wp_json_encode( $x + array( 'course' => 1, 'location' => 1, 'date' => $D( 30 ), 'first_name' => 'Test', 'last_name' => 'Person', 'email' => 'a@example.com', 'phone' => '0400 000 000', 'note' => '', 'pay' => 'deposit', 'website' => '' ) ) ); return rest_do_request( $r ); };
foreach ( array( 'honeypot' => array( 'website' => 'x' ), 'inactive course' => array( 'course' => 2 ), 'location' => array( 'location' => 9 ), 'date' => array( 'date' => "2027-03-02' OR 1=1" ), 'array date' => array( 'date' => array( 'x' ) ), 'email' => array( 'email' => 'nope' ), 'phone' => array( 'phone' => '12' ), 'name' => array( 'first_name' => array( 'a' ) ) ) as $k => $x ) { $ok( "refuses $k", 400 === $post( $x )->get_status() ); }
$ok( 'refuses holiday date', 409 === $post( array( 'date' => $D( 19 ) ) )->get_status() );
$r = $post( array( 'first_name' => '<script>x</script>Jo', 'price' => 1, 'total' => 1 ) );
$ok( 'books', 201 === $r->get_status() );
$b = $wpdb->get_row( 'SELECT * FROM ' . asbk_table( 'bookings' ) . ' ORDER BY id DESC LIMIT 1' );
$ok( 'held, right end day, price from the course, name cleaned', 'held' === $b->status && $b->end_date === $D( 32 ) && 1000.0 === (float) $b->total && 'Jo' === $b->first_name );
foreach ( array( 28, 29, 30, 31, 32 ) as $x ) { $ok( "overlap refused at day $x, other location too", 409 === $post( array( 'date' => $D( $x ), 'location' => 2 ) )->get_status() ); $_SERVER['REMOTE_ADDR'] = "203.0.113.$x"; }
$orders = function ( $id ) { return wc_get_orders( array( 'limit' => -1, 'meta_key' => '_asbk_booking', 'meta_value' => $id ) ); };
$o = $orders( $b->id )[0];
$ok( 'order has a country, which Square needs', '' !== $o->get_billing_country() && WC()->countries->get_base_country() === $o->get_billing_country() );
$ok( 'deposit order is 25%', 250.0 === (float) $o->get_total() && 'pending' === $o->get_status() );
$o->set_payment_method( 'square_credit_card' ); $o->set_payment_method_title( 'Card' ); $o->payment_complete( 'T1' ); asbk_order_paid( $o->get_id() ); $o->update_status( 'completed' );
$b = asbk_get( $b->id );
$ok( 'paid once and confirmed', 'confirmed' === $b->status && 250.0 === asbk_paid( $b->id ) );
$to = array_map( function ( $m ) { return is_array( $m['to'] ) ? implode( $m['to'] ) : $m['to']; }, array_filter( $mails, function ( $m ) { return false !== stripos( $m['subject'], 'booking' ); } ) );
$ok( 'one email each to customer and owner', 1 === count( array_keys( $to, 'a@example.com' ) ) && 1 === count( array_keys( $to, 'owner@example.com' ) ) );
$ref = wc_create_refund( array( 'order_id' => $o->get_id(), 'amount' => 50 ) );
$ok( 'refund tracked', ! is_wp_error( $ref ) && 200.0 === asbk_paid( $b->id ) );

$bal = asbk_order( $b, 100, 'Balance' ); $mails = array(); $bal->set_payment_method( 'square_credit_card' ); $bal->payment_complete( 'T3' );
$subj = array_column( $mails, 'subject' );
$ok( 'balance adds up, customer and owner told once each, no shop emails', 300.0 === asbk_paid( $b->id ) && 2 === count( $subj ) );

// Time limit passed, someone else took the dates, then the first person pays.
$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
$post( array( 'date' => $D( 50 ), 'email' => 'b@example.com', 'pay' => 'full' ) ); $b1 = $wpdb->get_row( 'SELECT * FROM ' . asbk_table( 'bookings' ) . ' ORDER BY id DESC LIMIT 1' );
$ok( 'full order is the full price', 1000.0 === (float) $orders( $b1->id )[0]->get_total() );
asbk_save( array( 'hold_until' => time() - 5 ), $b1->id );
$ok( 'dates open again after the limit', 201 === $post( array( 'date' => $D( 51 ), 'email' => 'c@example.com' ) )->get_status() );
wc_load_cart(); wc_clear_notices(); do_action( 'woocommerce_before_pay_action', $orders( $b1->id )[0] );
$ok( 'late payment is stopped', 1 === wc_notice_count( 'error' ) ); wc_clear_notices();
$orders( $b1->id )[0]->payment_complete( 'T2' );
$ok( 'late money recorded, not confirmed', 'confirmed' !== asbk_get( $b1->id )->status && 1000.0 === asbk_paid( $b1->id ) && false !== strpos( end( $mails )['subject'] . implode( array_column( $mails, 'subject' ) ), 'attention' ) );
for ( $i = 0; $i < 9; $i++ ) { $last = $post( array( 'date' => $D( 100 + 5 * $i ) ) )->get_status(); }
$ok( 'stops repeated tries', 429 === $last );

// Calendar text.
$ics = asbk_ics( array( asbk_ics_event( 'x', '2027-03-02', '2027-03-04', "A,b;c\nBEGIN:VEVENT", str_repeat( 'é', 90 ), '' ) ) );
$ok( 'calendar safe and folded', 1 === substr_count( $ics, "\r\nBEGIN:VEVENT\r\n" ) && false !== strpos( $ics, 'DTEND;VALUE=DATE:20270305' ) && max( array_map( 'strlen', explode( "\r\n", $ics ) ) ) <= 75 );
// Reminders go once.
asbk_save( array( 'start_date' => $D( 5 ), 'end_date' => $D( 7 ) ), $b->id ); $mails = array(); do_action( 'asbk_daily' ); do_action( 'asbk_daily' );
$ok( 'one reminder', 1 === count( array_filter( $mails, function ( $m ) { return 0 === strpos( $m['subject'], 'Reminder' ); } ) ) );

// Owner actions. Each handler ends in a redirect, caught here. $break makes matching queries fail.
$break = ''; add_filter( 'query', function ( $q ) use ( &$break ) { return $break && preg_match( $break, $q ) ? 'SELECT broken FROM nowhere_at_all' : $q; } );
$sd = $wpdb->suppress_errors( true );
require_once WP_PLUGIN_DIR . '/appsunder-bookings/includes/admin.php';
add_filter( 'wp_redirect', function () { throw new Exception( 'back' ); } );
$do = function ( $what, $id, $in = array() ) use ( &$mails ) { $_POST = wp_slash( $in ); $mails = array(); try { call_user_func( 'asbk_do_' . $what, $id ); } catch ( Exception $e ) { unset( $e ); } $m = get_transient( 'asbk_msg_' . get_current_user_id() ); delete_transient( 'asbk_msg_' . get_current_user_id() ); return $m; };
$T = asbk_table( 'bookings' ); $P = asbk_table( 'payments' );
$make = function ( $day, $status, $total = 1000 ) use ( $D ) { return asbk_save( array( 'course' => 'C', 'location' => 'L', 'start_date' => $D( $day ), 'end_date' => $D( $day + 2 ), 'first_name' => 'T', 'email' => 't@example.com', 'phone' => '1', 'status' => $status, 'hold_until' => time() + 600, 'total' => $total ) ); };
$lock_sql = '/GET_LOCK/'; $save_sql = "/^UPDATE `$T`/"; $retries = function ( $h, $id ) { return count( as_get_scheduled_actions( array( 'hook' => 'asbk_retry_' . $h, 'args' => array( $id ), 'status' => 'pending' ) ) ); };

$x = $make( 200, 'confirmed' ); $break = $save_sql; $m = $do( 'status', $x, array( 'to' => 'cancelled', 'tell' => '1' ) ); $break = '';
$ok( 'failed cancel says so, no email', $m[1] && ! $mails && 'confirmed' === asbk_get( $x )->status );
$form = array( 'course' => 'C', 'people' => '1', 'first_name' => 'T', 'email' => 't@example.com', 'total' => '1000', 'start_date' => $D( 200 ), 'end_date' => $D( 202 ) );
$break = $save_sql; $m = $do( 'booking', $x, $form + array( 'tell' => '1' ) ); $break = '';
$ok( 'failed edit says so, no email', $m[1] && ! $mails );
// Someone else confirms the booking while the owner's save waits for the lock.
$c = $make( 210, 'cancelled' ); $y = $make( 220, 'confirmed' ); $once = false;
$race = function ( $q ) use ( &$once, $wpdb, $T, $c ) { if ( ! $once && false !== strpos( $q, 'GET_LOCK' ) ) { $once = true; $wpdb->dbh->query( "UPDATE `$T` SET status='confirmed' WHERE id=$c" ); } return $q; };
add_filter( 'query', $race ); $m = $do( 'booking', $c, array( 'start_date' => $D( 220 ), 'end_date' => $D( 222 ) ) + $form ); remove_filter( 'query', $race );
$ok( 'edit sees a change made while waiting', $m[1] && $D( 210 ) === asbk_get( $c )->start_date );

$h = $make( 230, 'held' ); $ho = asbk_order( asbk_get( $h ), 1000, 'Full' ); $break = "/^INSERT INTO `?$P/"; $m = $do( 'payment', $h, array( 'amount' => '1000' ) ); $break = '';
$ok( 'failed payment says so and leaves the order open', $m[1] && 0.0 === asbk_paid( $h ) && 'pending' === wc_get_order( $ho->get_id() )->get_status() );
$m = $do( 'payment', $h, array( 'amount' => '1000' ) );
$ok( 'cash on a held booking confirms it and closes the order', ! $m[1] && 'confirmed' === asbk_get( $h )->status && 'cancelled' === wc_get_order( $ho->get_id() )->get_status() );

$z = $make( 240, 'confirmed' ); $do( 'balance', $z ); $o1 = $orders( $z )[0]; $o1->update_status( 'on-hold' ); $do( 'balance', $z );
$open = array_filter( $orders( $z ), function ( $o ) { return ! $o->has_status( 'cancelled' ); } );
$ok( 'only one balance order stays open, bank transfer ones too', 1 === count( $open ) && 2 === count( $orders( $z ) ) );
$break = $lock_sql; $m = $do( 'balance', $z ); $break = ''; $ok( 'busy calendar sends no payment link', $m[1] && ! $mails && 2 === count( $orders( $z ) ) );

// Online payment while the calendar is busy or the database refuses, then the retry.
foreach ( array( 'busy' => $lock_sql, 'refused' => $save_sql ) as $why => $sql ) {
	$q = $make( 'busy' === $why ? 250 : 260, 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $mails = array(); $break = $sql; $qo->payment_complete( 'T' . $why ); $break = '';
	$ok( "payment kept, not confirmed, retry planned: $why", 1000.0 === asbk_paid( $q ) && 'held' === asbk_get( $q )->status && ! $mails && $retries( 'asbk_order_paid', $qo->get_id() ) > 0 );
	do_action( 'asbk_retry_asbk_order_paid', $qo->get_id() ); do_action( 'asbk_retry_asbk_order_paid', $qo->get_id() );
	$ok( "retry confirms once: $why", 'confirmed' === asbk_get( $q )->status && 1000.0 === asbk_paid( $q ) && 2 === count( $mails ) );
}
// A confirmed booking stays confirmed when more money comes, even beside a pending one.
$w = $make( 270, 'confirmed' ); $make( 270, 'pending' ); asbk_order( asbk_get( $w ), 100, 'Balance' )->payment_complete( 'T9' );
$ok( 'confirmed stays confirmed', 'confirmed' === asbk_get( $w )->status );
// Bank transfer chosen after the time limit, when someone else has the dates.
$v = $make( 280, 'held' ); asbk_save( array( 'hold_until' => time() - 5 ), $v ); $make( 280, 'confirmed' ); $mails = array(); asbk_order( asbk_get( $v ), 1000, 'Full' )->update_status( 'on-hold' );
$ok( 'late bank transfer does not double book', 'cancelled' === asbk_get( $v )->status && false !== strpos( implode( array_column( $mails, 'subject' ) ), 'attention' ) );

// Second review round.
$over_sql = "/^SELECT \* FROM `$T` WHERE start_date/";
$q = $make( 290, 'held' ); $make( 290, 'confirmed' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $break = $over_sql; $qo->payment_complete( 'T10' ); $break = '';
$ok( 'unknown dates never confirm', 'held' === asbk_get( $q )->status && $retries( 'asbk_order_paid', $qo->get_id() ) > 0 );
$q = $make( 300, 'pending' ); $break = $over_sql; $m = $do( 'status', $q, array( 'to' => 'confirmed' ) ); $_SERVER['REMOTE_ADDR'] = '192.0.2.1'; $r = $post( array( 'date' => $D( 310 ) ) ); $g = new WP_REST_Request( 'GET', '/asbk/v1/dates' ); $g->set_param( 'course', 1 ); $g = rest_do_request( $g ); $break = '';
$ok( 'unknown dates stop the owner, a booking and the calendar', $m[1] && 'pending' === asbk_get( $q )->status && 500 === $r->get_status() && 500 === $g->get_status() );
$q = $make( 320, 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $break = "/^UPDATE `$P`/"; $mails = array(); $qo->payment_complete( 'T11' ); $break = '';
$ok( 'unsettled payment waits for the retry, no email yet', ! $mails && 'held' === asbk_get( $q )->status && $retries( 'asbk_order_paid', $qo->get_id() ) > 0 ); do_action( 'asbk_retry_asbk_order_paid', $qo->get_id() ); do_action( 'asbk_retry_asbk_order_paid', $qo->get_id() );
$subj = implode( array_column( $mails, 'subject' ) ); $ok( 'settled once, with the confirmation emails', 'confirmed' === asbk_get( $q )->status && 2 === count( $mails ) && false !== strpos( $subj, 'is confirmed' ) && false !== strpos( $subj, 'New booking' ) );
$q = $make( 330, 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $qo->update_status( 'on-hold' ); $was = asbk_get( $q )->status; $mails = array(); $qo->update_status( 'failed' ); $b = asbk_get( $q );
$ok( 'failed slow payment frees the dates after the time limit, owner told', 'pending' === $was && 'held' === $b->status && $b->hold_until > time() && 1 === count( preg_grep( '/payment failed/', array_column( $mails, 'subject' ) ) ) );
do_action( 'asbk_retry_asbk_order_waiting', $qo->get_id() ); $ok( 'late retry does not keep a failed order', 'held' === asbk_get( $q )->status );
$q = $make( 340, 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $break = $lock_sql; $qo->update_status( 'cancelled' ); $break = ''; $was = asbk_get( $q )->status; do_action( 'asbk_retry_asbk_order_cancelled', $qo->get_id() );
$ok( 'cancelling is retried', 'held' === $was && 'cancelled' === asbk_get( $q )->status );
$no = function () { return 0; }; add_filter( 'pre_as_schedule_single_action', $no ); $q = $make( 350, 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $mails = array(); $break = $lock_sql; $qo->payment_complete( 'T12' ); $break = ''; remove_filter( 'pre_as_schedule_single_action', $no );
$ok( 'owner told when a retry cannot be planned', false !== strpos( implode( array_column( $mails, 'subject' ) ), 'attention' ) );

// The order changes in another request while this one waits for the lock.
$own = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(); $OT = $own ? $wpdb->prefix . 'wc_orders' : $wpdb->posts; $OC = $own ? 'status' : 'post_status';
foreach ( array( array( 'failed', 'on-hold', 'pending' ), array( 'on-hold', 'failed', 'held' ), array( 'cancelled', 'on-hold', 'held' ) ) as $i => $c ) {
	$q = $make( 360 + 10 * $i, 'failed' === $c[0] ? 'pending' : 'held' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $oid = $qo->get_id(); $once = false;
	$race = function ( $s ) use ( &$once, $wpdb, $OT, $OC, $oid, $c ) { if ( ! $once && false !== strpos( $s, 'GET_LOCK' ) ) { $once = true; $wpdb->dbh->query( "UPDATE `$OT` SET $OC='wc-$c[1]' WHERE id=$oid" ); } return $s; };
	add_filter( 'query', $race ); $qo->update_status( $c[0] ); remove_filter( 'query', $race );
	$ok( "$c[0] order that is now $c[1] leaves the booking alone", $once && $c[2] === asbk_get( $q )->status );
}
$q = $make( 390, 'pending' ); $qo = asbk_order( asbk_get( $q ), 1000, 'Full' ); $break = "/^SELECT `$OC` FROM `$OT`/"; $qo->update_status( 'failed' ); $break = '';
$ok( 'unreadable order is retried', 'pending' === asbk_get( $q )->status && $retries( 'asbk_order_failed', $qo->get_id() ) > 0 );

// Privacy tools.
$erase = apply_filters( 'wp_privacy_personal_data_erasers', array() )['appsunder-bookings']['callback']; $export = apply_filters( 'wp_privacy_personal_data_exporters', array() )['appsunder-bookings']['callback'];
$old = $make( -20, 'confirmed' ); asbk_save( array( 'email' => 'p@example.com' ), $old );
$break = "/^SELECT \* FROM `$T` WHERE email/"; $ok( 'unreadable data is an error, not empty', is_wp_error( $erase( 'p@example.com' ) ) && is_wp_error( $export( 'p@example.com' ) ) );
$break = $save_sql; $r = $erase( 'p@example.com' ); $break = ''; $ok( 'failed erase is reported', 0 === $r['items_removed'] && 1 === $r['items_retained'] && $r['messages'] );
$r = $erase( 'p@example.com' ); $ok( 'erase works', 1 === $r['items_removed'] && '' === asbk_get( $old )->first_name );
as_unschedule_all_actions( 'asbk_retry_asbk_order_paid' ); as_unschedule_all_actions( 'asbk_retry_asbk_order_waiting' ); as_unschedule_all_actions( 'asbk_retry_asbk_order_cancelled' ); as_unschedule_all_actions( 'asbk_retry_asbk_order_failed' ); $wpdb->suppress_errors( $sd ); $_POST = array();

echo $fail ? "$fail of $n failed\n" : "all $n passed\n";
