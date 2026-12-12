<?php
/**
 * Plugin Name: Cart Tools for WooCommerce
 * Description: Add products with AJAX, customize the popup and side cart, and optimize WooCommerce performance with lazy loading and product caching.
 * Version: 2.1.5
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Requires Plugins: woocommerce
 * Author: Bullauge
 * Text Domain: cart-tools-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

// Older ZIP releases use the same PHP functions under a different plugin basename.
$caatc_old_plugin = 'custom-ajax-add-to-cart/custom-ajax-add-to-cart.php';
if ( defined( 'CAATC_VERSION' ) || (
    (
        in_array( $caatc_old_plugin, (array) get_option( 'active_plugins', array() ), true ) ||
        ( is_multisite() && array_key_exists( $caatc_old_plugin, (array) get_site_option( 'active_sitewide_plugins', array() ) ) )
    ) && file_exists( WP_PLUGIN_DIR . '/' . $caatc_old_plugin )
) ) {
    register_activation_hook( __FILE__, static function () {
        wp_die( esc_html__( 'Deactivate the older copy of Cart Tools before activating this version.', 'cart-tools-for-woocommerce' ), '', array( 'back_link' => true ) );
    } );
    add_action( 'admin_notices', static function () {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Deactivate the older copy of Cart Tools before activating this version.', 'cart-tools-for-woocommerce' ) . '</p></div>';
        }
    } );
    return;
}

define( 'CAATC_PLUGIN_FILE', __FILE__ );
require_once __DIR__ . '/includes/cart-tools.php';
