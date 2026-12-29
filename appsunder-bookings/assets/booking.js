/* AppSunder Bookings: the calendar and sending the form. The server checks everything again. */
( function () {
	'use strict';
	var cfg = window.asbkConfig;
	if ( ! cfg ) { return; }

	// Dates are plain "2027-03-02" text, handled in UTC so no time zone can shift a day.
	function toDate( s ) { return new Date( s + 'T00:00:00Z' ); }
	function toText( d ) { return d.toISOString().slice( 0, 10 ); }
	function add( s, n ) { var d = toDate( s ); d.setUTCDate( d.getUTCDate() + n ); return toText( d ); }
	function show( s, opts ) {
		opts.timeZone = 'UTC';
		try { return new Intl.DateTimeFormat( cfg.locale, opts ).format( toDate( s ) ); } catch ( e ) { return new Intl.DateTimeFormat( 'en-AU', opts ).format( toDate( s ) ); }
	}
	var LONG = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };

	function setup( form ) {
		var $ = function ( q ) { return form.querySelector( q ); };
		var open = [], set = {}, days = 1, month = '', chosen = '', request = 0;

		function val( name ) { var e = form.querySelector( '[name="' + name + '"]:checked' ); return e ? e.value : ''; }

		function prices() {
			var c = $( '[name="course"]:checked' ), dep = c.dataset.deposit;
			$( '.asbk-full' ).textContent = c.dataset.full;
			$( '.asbk-deposit' ).textContent = dep;
			$( '.asbk-deposit-choice' ).hidden = ! dep;
			if ( ! dep ) { $( '[name="pay"][value="full"]' ).checked = true; }
			$( '.asbk-later' ).hidden = val( 'pay' ) !== 'deposit';
			$( '.asbk-later b' ).textContent = c.dataset.later;
		}

		function draw() {
			var box = $( '.asbk-days' ), first = month + '-01', lead = ( toDate( first ).getUTCDay() + ( cfg.monday ? 6 : 0 ) ) % 7, end = chosen ? add( chosen, days - 1 ) : '';
			box.textContent = '';
			$( '.asbk-month' ).textContent = show( first, { month: 'long', year: 'numeric' } );
			for ( var i = 0; i < lead; i++ ) { box.appendChild( document.createElement( 'span' ) ); }
			for ( var d = first; d.slice( 0, 7 ) === month; d = add( d, 1 ) ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.textContent = String( +d.slice( 8 ) );
				b.dataset.date = d;
				b.disabled = ! set[ d ];
				b.setAttribute( 'aria-label', show( d, LONG ) + ', ' + ( set[ d ] ? cfg.text.open : cfg.text.taken ) );
				if ( chosen && d >= chosen && d <= end ) { b.className = 'asbk-in'; }
				if ( d === chosen ) { b.setAttribute( 'aria-pressed', 'true' ); }
				box.appendChild( b );
			}
			$( '.asbk-prev' ).disabled = ! open.length || month <= open[ 0 ].slice( 0, 7 );
			$( '.asbk-next' ).disabled = ! open.length || month >= open[ open.length - 1 ].slice( 0, 7 );
			var msg = ! open.length ? cfg.text.none : '';
			if ( chosen ) {
				msg = days > 1 ? cfg.text.chosen.replace( '%1$s', show( chosen, LONG ) ).replace( '%2$s', show( end, LONG ) ) : cfg.text.one.replace( '%s', show( chosen, LONG ) );
			}
			$( '.asbk-chosen' ).textContent = msg;
		}

		function load() {
			var mine = ++request;
			$( '.asbk-chosen' ).textContent = cfg.text.loading;
			return fetch( cfg.api + 'dates' + ( cfg.api.indexOf( '?' ) > -1 ? '&' : '?' ) + 'course=' + encodeURIComponent( val( 'course' ) ), { cache: 'no-store', credentials: 'omit' } )
				.then( function ( r ) { if ( ! r.ok ) { throw new Error(); } return r.json(); } )
				.then( function ( data ) {
					if ( mine !== request ) { return; }
					open = data.open;
					days = data.days;
					set = {};
					open.forEach( function ( d ) { set[ d ] = true; } );
					if ( chosen && ! set[ chosen ] ) { chosen = ''; }
					if ( ! chosen || ! month ) { month = ( chosen || open[ 0 ] || toText( new Date() ) ).slice( 0, 7 ); }
					draw();
				} )
				.catch( function () { if ( mine === request ) { $( '.asbk-chosen' ).textContent = cfg.text.error; } } );
		}

		function fail( message, field ) {
			$( '.asbk-error' ).textContent = message;
			form.querySelectorAll( '[aria-invalid]' ).forEach( function ( e ) { e.removeAttribute( 'aria-invalid' ); } );
			var e = field === 'date' ? $( '.asbk-days button:not(:disabled)' ) : field && form.querySelector( '[name="' + field + '"]' );
			if ( e ) { if ( field !== 'date' ) { e.setAttribute( 'aria-invalid', 'true' ); } e.focus(); }
		}

		var wk = $( '.asbk-week' );
		for ( var i = 0; i < 7; i++ ) {
			var s = document.createElement( 'span' );
			s.textContent = show( add( cfg.monday ? '2024-01-01' : '2023-12-31', i ), { weekday: 'short' } );
			wk.appendChild( s );
		}

		form.addEventListener( 'input', function ( e ) {
			form.querySelectorAll( '[name="' + e.target.name + '"][aria-invalid]' ).forEach( function ( x ) { x.removeAttribute( 'aria-invalid' ); $( '.asbk-error' ).textContent = ''; } );
		} );
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.name === 'course' ) { prices(); load(); }
			if ( e.target.name === 'pay' ) { prices(); }
		} );
		$( '.asbk-days' ).addEventListener( 'click', function ( e ) {
			var b = e.target.closest( 'button' );
			if ( ! b || b.disabled ) { return; }
			chosen = b.dataset.date;
			draw();
			$( '[data-date="' + chosen + '"]' ).focus();
			$( '.asbk-error' ).textContent = '';
		} );
		function move( n ) { return function () { var d = toDate( month + '-01' ); d.setUTCMonth( d.getUTCMonth() + n ); month = toText( d ).slice( 0, 7 ); draw(); }; }
		$( '.asbk-prev' ).addEventListener( 'click', move( -1 ) );
		$( '.asbk-next' ).addEventListener( 'click', move( 1 ) );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var btn = $( '.asbk-submit' ), label = btn.textContent, body = { course: val( 'course' ), location: val( 'location' ), pay: val( 'pay' ), date: chosen };
			[ 'first_name', 'last_name', 'email', 'phone', 'note', 'website' ].forEach( function ( n ) { body[ n ] = form.querySelector( '[name="' + n + '"]' ).value; } );
			if ( btn.disabled ) { return; }
			fail( '' );
			btn.disabled = true;
			btn.textContent = cfg.text.sending;
			function done() { btn.disabled = false; btn.textContent = label; }
			fetch( cfg.api + 'book', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( body ) } )
				.then( function ( r ) { return r.json().then( function ( data ) { return { ok: r.ok, status: r.status, data: data }; } ); } )
				.then( function ( r ) {
					if ( r.ok ) { window.location.assign( r.data.pay_url ); return; }
					done();
					var field = r.data.data && r.data.data.field;
					if ( r.status === 409 ) { chosen = ''; load().then( function () { fail( r.data.message, field ); } ); return; }
					fail( r.data.message, field );
				} )
				.catch( function () { done(); fail( cfg.text.error ); } );
		} );
		// Coming back from the payment page should not leave the button stuck.
		window.addEventListener( 'pageshow', function ( e ) { if ( e.persisted ) { window.location.reload(); } } );
		prices();
		load();
	}
	document.querySelectorAll( 'form.asbk' ).forEach( setup );
} )();
