<?php
/**
 * Plugin Name:       KISS Miete
 * Description:       Rent out anything by the day: rooms, tools, vehicles. Calendar with prices, requests by email, contract, key handover and simple accounting. No shop needed, no ads.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       kiss-miete
 * Update URI:        https://github.com/sybnex/wordpress-renting-plugin
 */

defined( 'ABSPATH' ) || exit;

define( 'KM_VERSION', '0.2.0' );
define( 'KM_URL', plugin_dir_url( __FILE__ ) );

require __DIR__ . '/inc/data.php';
require __DIR__ . '/inc/bookings.php';
require __DIR__ . '/inc/mail.php';
require __DIR__ . '/inc/frontend.php';
require __DIR__ . '/inc/update.php';
if ( is_admin() ) {
	require __DIR__ . '/inc/admin.php';
	require __DIR__ . '/inc/pages.php';
}

register_activation_hook( __FILE__, function () {
	km_load_language();
	km_install();
	km_register_types();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'km_daily' );
	unregister_post_type( 'km_object' );
	flush_rewrite_rules();
} );
