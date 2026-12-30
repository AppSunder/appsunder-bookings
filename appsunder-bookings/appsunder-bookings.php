<?php
/**
 * Plugin Name: AppSunder Bookings
 * Plugin URI: https://github.com/AppSunder/appsunder-bookings
 * Description: Take course and trip bookings one at a time, with holidays, locations, deposits and a calendar feed. Payment goes through WooCommerce.
 * Version: 1.0.2
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: AppSunder
 * Author URI: https://appsunder.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: appsunder-bookings
 */

defined( 'ABSPATH' ) || exit;

define( 'ASBK_VERSION', '1.0.2' );
define( 'ASBK_FILE', __FILE__ );
define( 'ASBK_CAP', 'manage_woocommerce' );

require __DIR__ . '/includes/store.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/public.php';
require __DIR__ . '/includes/payments.php';
require __DIR__ . '/includes/privacy.php';
if ( is_admin() ) {
	require __DIR__ . '/includes/admin.php';
}

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ASBK_FILE, true );
	}
} );

register_activation_hook( __FILE__, 'asbk_install' );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'asbk_daily' );
} );
