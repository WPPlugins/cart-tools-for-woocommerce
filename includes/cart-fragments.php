<?php
defined('ABSPATH') || exit;

// A successful Woo or CAATC purchase can render a classic mini-cart. Prime its
// stored thumbnails together, only if the template actually renders. Woo and
// extensions still determine every row's visibility, image, size and markup.
add_action('woocommerce_ajax_added_to_cart', static function () {
    add_action('woocommerce_before_mini_cart', 'caatc_prepare_mini_cart_images', 0);
});

function caatc_prepare_mini_cart_images() {
    remove_action('woocommerce_before_mini_cart', 'caatc_prepare_mini_cart_images', 0);
    add_filter('woocommerce_get_cart_contents', 'caatc_prime_purchased_cart_images', PHP_INT_MAX);
}

function caatc_prime_purchased_cart_images($lines) {
    remove_filter('woocommerce_get_cart_contents', 'caatc_prime_purchased_cart_images', PHP_INT_MAX);
    if (!is_array($lines) || count($lines) < 2) return $lines;
    $ids = array();
    foreach ($lines as $line) {
        $product = $line['data'] ?? null;
        if (!$product instanceof WC_Product || empty($line['quantity'])) continue;
        // The edit context reads Woo's stored ID without repeating frontend image filters.
        $id = (int) $product->get_image_id('edit');
        if (!$id && $product instanceof WC_Product_Variation) {
            $id = (int) ($product->get_parent_data()['image_id'] ?? 0);
        }
        if ($id > 0) $ids[$id] = $id;
    }
    if (count($ids) > 1) _prime_post_caches(array_values($ids), false, true);
    return $lines;
}

function caatc_has_fragment_extensions() {
    global $wp_filter;
    $hook_name = 'woocommerce_add_to_cart_fragments';
    if (has_filter('add_to_cart_fragments')) return true;
    if (!has_filter($hook_name)) return false;
    if (!isset($wp_filter[$hook_name]->callbacks)) return true;

    // WooCommerce always attaches its deprecated-hook relay, even on a pure
    // block shop. With no legacy listener the stock relay returns its input.
    foreach ($wp_filter[$hook_name]->callbacks as $callbacks) {
        foreach ($callbacks as $registration) {
            $callback = $registration['function'];
            if (!is_array($callback) || !is_object($callback[0])
                || 'WC_Deprecated_Filter_Hooks' !== get_class($callback[0])
                || 'maybe_handle_deprecated_hook' !== $callback[1]) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Old or cached clients send no mode. Give them the original fragment response.
 * Extensions can build their fragments from the mini-cart markup or its hooks,
 * so supply the complete classic response whenever a fragment filter is present.
 */
function caatc_build_cart_fragments($configured_mode, $requested_mode) {
    if ('block' === $requested_mode
        && in_array($configured_mode, array('auto', 'block'), true)
        && !caatc_has_fragment_extensions()) {
        return (object) array();
    }

    ob_start();
    woocommerce_mini_cart();
    $mini_cart_html = ob_get_clean();
    return apply_filters('woocommerce_add_to_cart_fragments', array(
        'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart_html . '</div>',
    ));
}
