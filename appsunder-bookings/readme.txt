=== AppSunder Bookings ===
Contributors: appsunder
Tags: booking, courses, deposits, woocommerce, ical
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take course and trip bookings one at a time, with holidays, locations, deposits and a calendar feed.

== Description ==

For guides, trainers and other people who run one booking at a time. A customer picks a course, a location and a start date, then pays in full or leaves a deposit through your WooCommerce checkout.

* One booking at a time across every course and location, so you are never double booked.
* Courses that run over several days block every day they cover.
* Holidays for a single day or a range, once or every year.
* Deposits, balances, cash and bank payments, and refunds tracked on each booking.
* A private calendar link for iPhone, Mac, Google Calendar and Outlook.
* Confirmation, change, cancellation and reminder emails, in your shop's email design.
* Works with WordPress's own tools for exporting and erasing personal data.

Card details are never handled by this plugin. Payment is taken by whichever WooCommerce payment method you use.

This plugin sends nothing to any outside service.

== Installation ==

1. Install and set up WooCommerce with at least one payment method.
2. Activate AppSunder Bookings.
3. Under Bookings, add your courses, locations and holidays.
4. Put `[asbk_booking]` on a page.

== Frequently Asked Questions ==

= Can customers change or cancel their own booking? =

No. They contact you, and you change it under Bookings.

= Does cancelling a booking refund the customer? =

No. Refund the WooCommerce order, and the refund shows on the booking.

= Can it take several bookings on the same day? =

No. It is made for one person or team running one booking at a time. A booking blocks its dates for every course and location.

= Does it add tax? =

No. The price you enter is the price the customer pays, and no tax line is added to the order. If you charge tax, enter prices with it included.

= How soon do changes show in my calendar? =

Your calendar app decides how often it checks the link. It can take several hours.

== Changelog ==

= 1.0.2 =
* The owner's screens load their styles from a file, the way WordPress recommends.
* The owner's screens no longer scroll sideways on a phone.
* Clearer answers about tax and bookings on the same day.

= 1.0.1 =
* The payment page no longer asks for a billing address when paying with Square.

= 1.0.0 =
* First release.
