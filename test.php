<?php
// Rule checks. Run on a throwaway site only: wp eval-file test.php. Restores the options it changes.
global $wpdb; $fail = 0; $n = 0;
$ok = function ( $what, $pass ) use ( &$fail, &$n ) { $n++; if ( ! $pass ) { $fail++; echo "FAIL $what\n"; } };
$keep = array(); foreach ( array( 'asbk_courses', 'asbk_locations', 'asbk_holidays', 'asbk_settings' ) as $o ) { $keep[ $o ] = get_option( $o ); }
$first_id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . asbk_table( 'bookings' ) );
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

foreach ( $wpdb->get_col( 'SELECT id FROM ' . asbk_table( 'bookings' ) . " WHERE id > $first_id" ) as $id ) { foreach ( $orders( $id ) as $o ) { $o->delete( true ); } $wpdb->delete( asbk_table( 'payments' ), array( 'booking_id' => $id ) ); $wpdb->delete( asbk_table( 'bookings' ), array( 'id' => $id ) ); }
foreach ( $keep as $o => $v ) { update_option( $o, $v ); }
echo $fail ? "$fail of $n failed\n" : "all $n passed\n";
