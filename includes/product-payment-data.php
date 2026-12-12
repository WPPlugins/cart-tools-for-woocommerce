<?php
defined('ABSPATH') || exit;

/** A variation's price and stock can differ from the product initially shown. */
function caatc_product_can_show_payments($product) {
    if (!$product || $product->get_status() !== 'publish' || post_password_required($product->get_id())
        || $product->is_type('external') || !$product->is_in_stock() || !$product->is_purchasable()) {
        return false;
    }
    if ((float) $product->get_price() > 0) {
        return true;
    }
    // A free lowest-priced variation must not hide the paid choices for the parent.
    return $product instanceof WC_Product_Variable && (float) $product->get_variation_price('max') > 0;
}

function caatc_product_payment_preview_product($product_id, $variation_id) {
    $product = wc_get_product($product_id);
    if (!$product || $product instanceof WC_Product_Variation || $product->get_status() !== 'publish'
        || post_password_required($product_id)) {
        return false;
    }
    if ($variation_id) {
        if (!$product instanceof WC_Product_Variable || !$product->is_purchasable() || !$product->is_in_stock()) {
            return false;
        }
        $variation = wc_get_product($variation_id);
        if (!$variation instanceof WC_Product_Variation || $variation->get_parent_id() !== $product_id
            || !$variation->variation_is_visible() || !$variation->variation_is_active()) {
            return false;
        }
        $product = $variation;
    }
    if ($product instanceof WC_Product_Grouped) {
        // A grouped product's own price is empty. The customer buys its children.
        $children = is_callable(array($product, 'get_visible_children'))
            ? $product->get_visible_children()
            : array_filter(array_map('wc_get_product', $product->get_children()), 'wc_products_array_filter_visible_grouped');
        foreach ($children as $child) {
            if (caatc_product_can_show_payments($child)) {
                return $product;
            }
        }
        return false;
    }
    return caatc_product_can_show_payments($product) ? $product : false;
}

/** Read-only, uncached preview. Checkout-only rules continue to run in WooCommerce. */
function caatc_ajax_product_payment_icons() {
    nocache_headers();
    if (!caatc_is_post_request()) {
        wp_send_json_error(array(), 405);
    }
    $product_id = caatc_post_integer( 'product_id', 1 );
    $variation_id = caatc_post_integer( 'variation_id', 0, '0' );
    if ($product_id === false || $variation_id === false) {
        wp_send_json_error(array(), 400);
    }
    $html = '';
    $woo = function_exists('WC') ? WC() : null;
    if (!empty(caatc_get_options()['show_product_payment_icons']) && $woo && $woo->session && $woo->cart) {
        try {
            $product = caatc_product_payment_preview_product($product_id, $variation_id);
            if ($product) {
                // No artificial line items or totals. On a first visit Woo can already report
                // applicable gateways even though this empty cart does not yet need payment.
                $gateways = $woo->payment_gateways()->get_available_payment_gateways();
                $price = (float) $product->get_price();
                foreach ($gateways as $key => $gateway) {
                    if ($gateway->enabled === 'no' || ($gateway->max_amount > 0 && $price > $gateway->max_amount)) {
                        unset($gateways[$key]);
                    }
                }
                require_once __DIR__ . '/payment-icons.php';
                $html = caatc_render_payment_icon_list($gateways, '', false);
            }
        } catch (Throwable $error) {
            // Some extensions require a checkout address before they can resolve payment methods.
        }
    }
    wp_send_json_success(array('html' => $html));
}
