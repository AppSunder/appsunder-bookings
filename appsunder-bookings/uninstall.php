<?php
/**
 * Bookings are kept when the plugin is deleted, unless the owner chose otherwise in Settings.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$asbk_settings = (array) get_option( 'asbk_settings', array() );
if ( ! empty( $asbk_settings['delete_data'] ) ) {
	global $wpdb;
	foreach ( array( 'bookings', 'payments' ) as $asbk_name ) {
		// phpcs:ignore WordPress.DB
		if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'asbk_' . $asbk_name ) ) ) {
			// Keep the settings, so deleting the plugin again finishes the job.
			wp_die( esc_html__( 'The bookings could not be deleted, so the plugin was kept. Please ask your host to allow deleting database tables, then try again.', 'appsunder-bookings' ) );
		}
	}
	foreach ( array( 'courses', 'locations', 'holidays', 'settings', 'feed_token', 'db_version' ) as $asbk_name ) {
		delete_option( 'asbk_' . $asbk_name );
	}
}
