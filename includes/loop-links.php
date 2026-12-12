<?php
defined( 'ABSPATH' ) || exit;

/** The ordinary simple-product handler is the only safe replacement for an archive GET. */
function caatc_can_add_loop_product( $product ) {
    return $product instanceof WC_Product && $product->is_type( 'simple' )
        && 'publish' === $product->get_status() && ! post_password_required( $product->get_id() )
        && $product->is_purchasable() && $product->is_in_stock() && ! $product->has_options()
        && $product->supports( 'ajax_add_to_cart' )
        && ! has_action( 'woocommerce_add_to_cart_handler_simple' )
        && 'simple' === apply_filters( 'woocommerce_add_to_cart_handler', $product->get_type(), $product );
}

add_filter( 'woocommerce_loop_add_to_cart_args', static function ( $args, $product ) {
    if ( is_array( $args ) && isset( $args['attributes'] ) && is_array( $args['attributes'] ) && caatc_can_add_loop_product( $product ) ) {
        $args['attributes']['data-caatc-simple'] = (string) $product->get_id();
    }
    return $args;
}, 20, 2 );

/** Verify plain links from builders without altering the session or disclosing private products. */
add_action( 'wc_ajax_caatc_loop_product', static function () {
    nocache_headers();
    if ( ! caatc_is_post_request() ) {
        wp_send_json_error( array(), 405 );
    }
    $id = caatc_post_integer( 'product_id', 1 );
    if ( false === $id ) {
        wp_send_json_error( array(), 400 );
    }
    wp_send_json_success( array( 'eligible' => caatc_can_add_loop_product( wc_get_product( $id ) ) ) );
} );
