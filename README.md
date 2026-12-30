# AppSunder Bookings

A small WordPress plugin for people who run one booking at a time, such as guides and trainers. Customers pick a course, a location and a date, then pay in full or leave a deposit through WooCommerce.

- One booking at a time across every course and location, checked on the server under a lock.
- Holidays for one day or a range, once or every year.
- Deposits, balances, cash payments and refunds tracked on each booking.
- A private calendar link for iCloud, Google Calendar and Outlook.
- No customer accounts, no file uploads, and card details never touch this plugin.

## Install

You need WordPress 6.5, PHP 7.4 and WooCommerce with a payment method set up.

1. Download `appsunder-bookings.zip` from the [latest release](https://github.com/AppSunder/appsunder-bookings/releases/latest).
2. In WordPress, go to Plugins, Add New, Upload Plugin, then activate it.
3. Under Bookings, add your courses, locations and holidays.
4. Put `[asbk_booking]` on a page to show the form.

Prices are what the customer pays: the plugin adds no tax line. Updates are installed by hand from the releases page for now.

The plugin's code is in `appsunder-bookings/`.

## Tests

On a throwaway site with WooCommerce and the plugin active:

    wp eval-file test.php

Never run it on a live site: it changes the settings while it runs, then puts them back.

## Licence

GPL 2.0 or later.
