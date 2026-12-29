<?php
/**
 * The booking form, and the two addresses it talks to.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', function () {
	// Both are for visitors who are not signed in, so everything sent is checked again here.
	register_rest_route( 'asbk/v1', '/dates', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'asbk_rest_dates',
	) );
	register_rest_route( 'asbk/v1', '/book', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'asbk_rest_book',
	) );
} );

function asbk_rest_dates( WP_REST_Request $req ) {
	$course = asbk_courses( true )[ (int) $req['course'] ] ?? null;
	if ( ! $course ) {
		return new WP_Error( 'asbk_course', __( 'Please choose a course.', 'appsunder-bookings' ), array( 'status' => 400 ) );
	}
	try {
		$open = asbk_open_dates( (int) $course['days'] );
	} catch ( Asbk_Dates_Unknown $e ) {
		return asbk_not_saved();
	}
	$res = new WP_REST_Response( array( 'days' => (int) $course['days'], 'open' => $open ) );
	$res->header( 'Cache-Control', 'no-store, max-age=0' );
	$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
	return $res;
}

function asbk_fail( $field, $message, $status = 400 ) {
	return new WP_Error( 'asbk_' . $field, $message, array( 'status' => $status, 'field' => $field ) );
}

function asbk_rest_book( WP_REST_Request $req ) {
	$text = function ( $key, $max ) use ( $req ) {
		return mb_substr( sanitize_text_field( is_string( $req[ $key ] ) ? $req[ $key ] : '' ), 0, $max );
	};
	// A field people never see. Only bots fill it in.
	if ( '' !== $text( 'website', 50 ) ) {
		return asbk_fail( 'form', __( 'Something went wrong. Please try again.', 'appsunder-bookings' ) );
	}
	$ip    = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$key   = 'asbk_try_' . substr( wp_hash( $ip ), 0, 20 );
	$tries = (int) get_transient( $key );
	if ( $tries >= 8 ) {
		return asbk_fail( 'form', __( 'Too many tries. Please wait half an hour, or contact us.', 'appsunder-bookings' ), 429 );
	}
	$course    = asbk_courses( true )[ (int) $req['course'] ] ?? null;
	$location  = asbk_locations( true )[ (int) $req['location'] ] ?? null;
	$date      = asbk_date( $req['date'] );
	$first     = $text( 'first_name', 100 );
	$last      = $text( 'last_name', 100 );
	$email     = sanitize_email( $text( 'email', 190 ) );
	$phone     = $text( 'phone', 50 );
	$note      = mb_substr( sanitize_textarea_field( is_string( $req['note'] ) ? $req['note'] : '' ), 0, 2000 );
	if ( ! $course ) {
		return asbk_fail( 'course', __( 'Please choose a course.', 'appsunder-bookings' ) );
	}
	if ( ! $location ) {
		return asbk_fail( 'location', __( 'Please choose a location.', 'appsunder-bookings' ) );
	}
	if ( ! $date ) {
		return asbk_fail( 'date', __( 'Please choose a date.', 'appsunder-bookings' ) );
	}
	if ( '' === $first ) {
		return asbk_fail( 'first_name', __( 'Please enter your first name.', 'appsunder-bookings' ) );
	}
	if ( '' === $last ) {
		return asbk_fail( 'last_name', __( 'Please enter your last name.', 'appsunder-bookings' ) );
	}
	if ( ! is_email( $email ) ) {
		return asbk_fail( 'email', __( 'Please enter a valid email address.', 'appsunder-bookings' ) );
	}
	if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 8 ) {
		return asbk_fail( 'phone', __( 'Please enter a valid phone number.', 'appsunder-bookings' ) );
	}
	set_transient( $key, $tries + 1, 30 * MINUTE_IN_SECONDS );

	$days = (int) $course['days'];
	$id   = asbk_locked( function () use ( $course, $location, $date, $days, $first, $last, $email, $phone, $note ) {
		if ( ! in_array( $date, asbk_open_dates( $days ), true ) ) {
			return asbk_fail( 'date', __( 'Sorry, that date has just been taken. Please choose another.', 'appsunder-bookings' ), 409 );
		}
		return asbk_save( array(
			'course'        => $course['name'],
			'people'        => (int) $course['people'],
			'location'      => $location['name'],
			'start_date'    => $date,
			'end_date'      => asbk_add_days( $date, $days - 1 ),
			'first_name'    => $first,
			'last_name'     => $last,
			'email'         => $email,
			'phone'         => $phone,
			'customer_note' => $note,
			'status'        => 'held',
			'hold_until'    => time() + 60 * (int) asbk_setting( 'hold_minutes' ),
			'total'         => (float) $course['price'],
		) );
	} );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$booking = $id ? asbk_get( $id ) : null;
	if ( ! $booking ) {
		return asbk_fail( 'form', __( 'Something went wrong. Please try again.', 'appsunder-bookings' ), 500 );
	}
	$deposit = asbk_deposit( $course );
	$part    = 'deposit' === $req['pay'] && $deposit > 0;
	$order   = asbk_order( $booking, $part ? $deposit : (float) $course['price'], $part ? __( 'Deposit', 'appsunder-bookings' ) : __( 'Full payment', 'appsunder-bookings' ) );
	if ( is_wp_error( $order ) ) {
		asbk_save( array( 'status' => 'cancelled' ), $id );
		return asbk_fail( 'form', __( 'Something went wrong. Please try again.', 'appsunder-bookings' ), 500 );
	}
	return new WP_REST_Response( array( 'pay_url' => $order->get_checkout_payment_url() ), 201 );
}

add_shortcode( 'asbk_booking', function () {
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	$courses   = asbk_courses( true );
	$locations = asbk_locations( true );
	if ( ! $courses || ! $locations ) {
		return current_user_can( ASBK_CAP ) ? '<p>' . esc_html__( 'Add at least one course and one location under Bookings to show the form here.', 'appsunder-bookings' ) . '</p>' : '';
	}
	wp_enqueue_style( 'asbk', plugins_url( 'assets/booking.css', ASBK_FILE ), array(), ASBK_VERSION );
	wp_enqueue_script( 'asbk', plugins_url( 'assets/booking.js', ASBK_FILE ), array(), ASBK_VERSION, true );
	wp_add_inline_script( 'asbk', 'window.asbkConfig=' . wp_json_encode( array(
		'api'    => esc_url_raw( rest_url( 'asbk/v1/' ) ),
		'locale' => str_replace( '_', '-', get_locale() ),
		'monday' => 0 !== (int) get_option( 'start_of_week', 1 ),
		'text'   => array(
			'open'    => __( 'available', 'appsunder-bookings' ),
			'taken'   => __( 'not available', 'appsunder-bookings' ),
			/* translators: 1: first day, 2: last day */
			'chosen'  => __( 'Your dates: %1$s to %2$s', 'appsunder-bookings' ),
			/* translators: %s: date */
			'one'     => __( 'Your date: %s', 'appsunder-bookings' ),
			'none'    => __( 'There are no dates open at the moment. Please contact us.', 'appsunder-bookings' ),
			'loading' => __( 'Loading dates…', 'appsunder-bookings' ),
			'error'   => __( 'We could not load the calendar. Please refresh the page or contact us.', 'appsunder-bookings' ),
			'sending' => __( 'One moment…', 'appsunder-bookings' ),
			'pick'    => __( 'Please choose a date.', 'appsunder-bookings' ),
		),
	), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );

	$style = sprintf( '--asbk-accent:%s;--asbk-bg:%s;--asbk-text:%s;--asbk-on-accent:%s', asbk_setting( 'accent' ), asbk_setting( 'background' ), asbk_setting( 'text' ), asbk_contrast( asbk_setting( 'accent' ) ) );
	$uid   = wp_unique_id( 'asbk' );
	ob_start();
	?>
	<form class="asbk" style="<?php echo esc_attr( $style ); ?>" novalidate>
		<fieldset>
			<legend><?php esc_html_e( 'Choose your course', 'appsunder-bookings' ); ?></legend>
			<?php $first = true; foreach ( $courses as $id => $c ) : $deposit = asbk_deposit( $c ); ?>
				<label class="asbk-card">
					<input type="radio" name="course" value="<?php echo (int) $id; ?>" data-full="<?php echo esc_attr( asbk_money( $c['price'] ) ); ?>" data-deposit="<?php echo esc_attr( $deposit ? asbk_money( $deposit ) : '' ); ?>" data-later="<?php echo esc_attr( $deposit ? asbk_money( $c['price'] - $deposit ) : '' ); ?>" <?php checked( $first ); ?>>
					<span class="asbk-card-body">
						<span class="asbk-card-head"><strong><?php echo esc_html( $c['name'] ); ?></strong><strong class="asbk-price"><?php echo esc_html( asbk_money( $c['price'] ) ); ?></strong></span>
						<span class="asbk-muted"><?php echo esc_html( asbk_people_label( (int) $c['people'] ) . ', ' . sprintf( /* translators: %d: number of days */ _n( '%d day', '%d days', (int) $c['days'], 'appsunder-bookings' ), (int) $c['days'] ) ); ?></span>
						<?php if ( '' !== $c['description'] ) : ?><span class="asbk-desc"><?php echo wp_kses( nl2br( $c['description'] ), array( 'br' => array(), 'strong' => array(), 'b' => array(), 'em' => array() ) ); ?></span><?php endif; ?>
					</span>
				</label>
			<?php $first = false; endforeach; ?>
		</fieldset>
		<fieldset>
			<legend><?php esc_html_e( 'Choose a location', 'appsunder-bookings' ); ?></legend>
			<div class="asbk-pills">
			<?php $first = 1 === count( $locations ); foreach ( $locations as $id => $l ) : ?>
				<label class="asbk-pill"><input type="radio" name="location" value="<?php echo (int) $id; ?>" <?php checked( $first ); ?>><span><?php echo esc_html( $l['name'] ); ?></span></label>
			<?php endforeach; ?>
			</div>
		</fieldset>
		<fieldset>
			<legend><?php esc_html_e( 'Choose your start date', 'appsunder-bookings' ); ?></legend>
			<div class="asbk-cal">
				<div class="asbk-cal-head">
					<button type="button" class="asbk-prev" aria-label="<?php esc_attr_e( 'Previous month', 'appsunder-bookings' ); ?>">&larr;</button>
					<strong class="asbk-month" aria-live="polite"></strong>
					<button type="button" class="asbk-next" aria-label="<?php esc_attr_e( 'Next month', 'appsunder-bookings' ); ?>">&rarr;</button>
				</div>
				<div class="asbk-week" aria-hidden="true"></div>
				<div class="asbk-days"></div>
			</div>
			<p class="asbk-chosen" role="status"></p>
		</fieldset>
		<fieldset>
			<legend><?php esc_html_e( 'Your details', 'appsunder-bookings' ); ?></legend>
			<div class="asbk-grid">
				<?php
				foreach ( array(
					'first_name' => array( __( 'First name', 'appsunder-bookings' ), 'text', 'given-name' ),
					'last_name'  => array( __( 'Last name', 'appsunder-bookings' ), 'text', 'family-name' ),
					'email'      => array( __( 'Email', 'appsunder-bookings' ), 'email', 'email' ),
					'phone'      => array( __( 'Phone', 'appsunder-bookings' ), 'tel', 'tel' ),
				) as $name => $f ) :
					?>
					<p><label for="<?php echo esc_attr( $uid . $name ); ?>"><?php echo esc_html( $f[0] ); ?></label><input id="<?php echo esc_attr( $uid . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="<?php echo esc_attr( $f[1] ); ?>" autocomplete="<?php echo esc_attr( $f[2] ); ?>" required></p>
				<?php endforeach; ?>
				<p class="asbk-wide"><label for="<?php echo esc_attr( $uid ); ?>note"><?php esc_html_e( 'Anything we should know? (optional)', 'appsunder-bookings' ); ?></label><textarea id="<?php echo esc_attr( $uid ); ?>note" name="note" rows="3" maxlength="2000"></textarea></p>
				<p class="asbk-trap" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></p>
			</div>
		</fieldset>
		<fieldset class="asbk-pay">
			<legend><?php esc_html_e( 'How would you like to pay?', 'appsunder-bookings' ); ?></legend>
			<div class="asbk-pills">
				<label class="asbk-pill"><input type="radio" name="pay" value="full" checked><span><?php esc_html_e( 'Pay in full', 'appsunder-bookings' ); ?> <b class="asbk-full"></b></span></label>
				<label class="asbk-pill asbk-deposit-choice"><input type="radio" name="pay" value="deposit"><span><?php esc_html_e( 'Pay a deposit', 'appsunder-bookings' ); ?> <b class="asbk-deposit"></b></span></label>
			</div>
			<p class="asbk-muted asbk-later" hidden><?php echo wp_kses( sprintf( /* translators: %s: amount of money */ __( 'You will have %s left to pay later.', 'appsunder-bookings' ), '<b></b>' ), array( 'b' => array() ) ); ?></p>
		</fieldset>
		<p class="asbk-error" role="alert"></p>
		<button type="submit" class="asbk-submit"><?php esc_html_e( 'Continue to payment', 'appsunder-bookings' ); ?></button>
		<p class="asbk-muted"><?php echo esc_html( asbk_setting( 'change_text' ) ); ?></p>
		<noscript><p><?php esc_html_e( 'Please turn on JavaScript to book online, or contact us directly.', 'appsunder-bookings' ); ?></p></noscript>
	</form>
	<?php
	// One line, so themes that add paragraph tags to page content leave it alone.
	return preg_replace( '/>\s*\n\s*</', '><', trim( ob_get_clean() ) );
} );

/** Black or white, whichever is easier to read on this colour. */
function asbk_contrast( $hex ) {
	$hex = ltrim( $hex, '#' );
	$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
	$sum = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$v    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$sum += $weight * ( $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ) );
	}
	return $sum > 0.18 ? '#000000' : '#ffffff';
}
