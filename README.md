# AppSunder Bookings

A small WordPress plugin for people who run one booking at a time, such as guides and trainers. Customers pick a course, a location and a date, then pay in full or leave a deposit through WooCommerce.

- One booking at a time across every course and location, checked on the server under a lock.
- Holidays for one day or a range, once or every year.
- Deposits, balances, cash payments and refunds tracked on each booking.
- A private calendar link for iCloud, Google Calendar and Outlook.
- No customer accounts, no file uploads, and card details never touch this plugin.

The plugin is in `appsunder-bookings/`. Put `[asbk_booking]` on a page to show the form.

## Tests

On a throwaway site with WooCommerce and the plugin active:

    wp eval-file test.php

Never run it on a live site: it changes the settings while it runs, then puts them back.

## Licence

GPL 2.0 or later.
