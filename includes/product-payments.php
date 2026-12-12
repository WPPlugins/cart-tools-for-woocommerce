<?php
defined( 'ABSPATH' ) || exit;

/** Called on wp, only for an enabled single-product view. */
function caatc_setup_product_payments() {
    $id = get_queried_object_id();
    $item = wc_get_product( $id );
    if ( ! $item || 'publish' !== $item->get_status() || post_password_required( $id ) ||
        $item->is_type( array( 'external', 'variation' ) ) || ! $item->is_in_stock() ||
        ( ! $item->is_type( 'grouped' ) && ! $item->is_purchasable() ) ) {
        return;
    }

    add_action( 'wp_enqueue_scripts', static function () {
        wp_enqueue_style( 'caatc-product-payments', plugins_url( 'css/product-payments.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
        wp_enqueue_script( 'caatc-product-payments', plugins_url( 'js/product-payments.js', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION, true );
    } );

    // Cached product pages contain only this empty slot. Gateway lookup happens in the visitor's session.
    $slot = static function () use ( $id ) {
        static $printed = false;
        if ( $printed ) {
            return '';
        }
        $printed = true;
        $options = caatc_get_options();
        return sprintf(
            '<div class="caatc-product-payments" data-design="%s" data-product-id="%d" data-endpoint="%s" hidden></div>',
            esc_attr( $options['product_payment_design'] ), $id, esc_url( WC_AJAX::get_endpoint( 'caatc_product_payment_icons' ) )
        );
    };

    // The normal template places this hook after the complete form, including the delivery notice.
    add_action( 'woocommerce_after_add_to_cart_form', static function () use ( $id, $slot ) {
        global $product;
        if ( $product instanceof WC_Product && $product->get_id() === $id ) {
            echo wp_kses( $slot(), array( 'div' => array( 'class' => true, 'data-design' => true, 'data-product-id' => true, 'data-endpoint' => true, 'hidden' => true ) ) );
        }
    }, 20 );

    // Native blocks may disable their compatibility hooks. Use the rendered main purchasing block then.
    $after_block = static function ( $html, $block, $instance ) use ( $id, $slot ) {
        if ( (int) ( $instance->context['postId'] ?? 0 ) === $id && false !== stripos( $html, '<form' ) ) {
            $html .= $slot();
        }
        return $html;
    };
    add_filter( 'render_block_woocommerce/add-to-cart-with-options', $after_block, 20, 3 );
    add_filter( 'render_block_woocommerce/add-to-cart-form', $after_block, 20, 3 );
}
