<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/stock-messages.php';

function caatc_variation_is_buyable($variation, $parent_id) {
    return $variation instanceof WC_Product_Variation && (int) $variation->get_parent_id() === $parent_id
        && $variation->variation_is_active() && $variation->variation_is_visible()
        && $variation->is_in_stock() && $variation->is_purchasable();
}

/** Explicit link attributes are binding. An unavailable shop default may fall back. */
function caatc_first_available_variation_attributes($product) {
    static $cache = array();
    if (!$product instanceof WC_Product_Variable || empty(caatc_get_options()['auto_select_variation'])) return array();
    $id = (int) $product->get_id();
    if (isset($cache[$id])) return $cache[$id];

    $saved = $product->get_default_attributes('edit');
    $attributes = array();
    $preferred = array();
    $requested = array();
    foreach ($product->get_variation_attributes() as $attribute => $values) {
        $name = wc_variation_attribute_name($attribute);
        $values = array_values(array_map('strval', $values));
        $attributes[$name] = $values;
        // Public product permalinks can preselect catalog attributes without changing the cart.
        if (isset($_GET[$name]) && is_string($_GET[$name]) && $_GET[$name] !== '') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preselection.
            $value = taxonomy_exists($attribute)
                ? sanitize_title(wp_unslash($_GET[$name])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                : sanitize_text_field(wp_unslash($_GET[$name])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!in_array($value, $values, true)) return $cache[$id] = array();
            $requested[$name] = $value;
            $preferred[$name] = $value;
        } else {
            $default = (string) ($saved[sanitize_title($attribute)] ?? '');
            if ($default !== '' && in_array($default, $values, true)) $preferred[$name] = $default;
        }
    }
    if (!$attributes) return $cache[$id] = array();

    // WooCommerce matches exact and "any" attributes in catalog order without
    // constructing an object for every child before the configured default.
    $full_selection = count($preferred) === count($attributes);
    $matched_id = 0;
    if ($full_selection) {
        $matched_id = (int) $product->get_data_store()->find_matching_product_variation($product, $preferred);
        if ($matched_id && caatc_variation_is_buyable(wc_get_product($matched_id), $id)) {
            return $cache[$id] = $preferred;
        }
        if (count($requested) === count($attributes)) return $cache[$id] = array();
    }

    $fallback = array();
    foreach ($product->get_children() as $child_id) {
        if ((int) $child_id === $matched_id) continue;
        $child = wc_get_product($child_id);
        if (!caatc_variation_is_buyable($child, $id)) continue;
        $fixed_attributes = $child->get_variation_attributes();
        $choice = array();
        $matches_preference = true;
        foreach ($attributes as $name => $values) {
            $fixed = (string) ($fixed_attributes[$name] ?? '');
            $value = $requested[$name] ?? ($fixed !== '' ? $fixed : ($preferred[$name] ?? ($values[0] ?? '')));
            if ($value === '' || !in_array($value, $values, true) || ($fixed !== '' && $value !== $fixed)) continue 2;
            $choice[$name] = $value;
            if (isset($preferred[$name]) && $preferred[$name] !== $value) $matches_preference = false;
        }
        // A later "any" variation can share the sold-out default's values.
        // Pick another allowed value which WooCommerce actually resolves.
        if ($full_selection && $choice === $preferred) {
            foreach ($attributes as $name => $values) {
                if (isset($requested[$name]) || ($fixed_attributes[$name] ?? '') !== '') continue;
                foreach ($values as $value) {
                    if ($value === $preferred[$name]) continue;
                    $alternative = $choice;
                    $alternative[$name] = $value;
                    $alternative_id = $product->get_data_store()->find_matching_product_variation($product, $alternative);
                    if ($alternative_id && caatc_variation_is_buyable(wc_get_product($alternative_id), $id)) {
                        return $cache[$id] = $alternative;
                    }
                }
            }
            continue;
        }
        if ($full_selection || $matches_preference) return $cache[$id] = $choice;
        if (!$fallback) $fallback = $choice;
    }
    return $cache[$id] = $fallback;
}

function caatc_is_displayed_variable_product($product) {
    return $product instanceof WC_Product_Variable && function_exists('is_product') && is_product()
        && (int)get_queried_object_id() === $product->get_id();
}

add_filter('woocommerce_product_get_default_attributes', static function ($defaults, $product) {
    if (!caatc_is_displayed_variable_product($product)) return $defaults;
    foreach (caatc_first_available_variation_attributes($product) as $name => $value) {
        $defaults[substr($name, strlen('attribute_'))] = $value;
    }
    return $defaults;
}, 20, 2);

add_filter('woocommerce_dropdown_variation_attribute_options_args', static function ($args) {
    $product = $args['product'] ?? null;
    if (!caatc_is_displayed_variable_product($product) || empty($args['attribute'])) return $args;
    $name = wc_variation_attribute_name($args['attribute']);
    if (!empty($args['selected']) || isset($_GET[$name])) return $args; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Keep WooCommerce's explicit permalink selection.
    $choice = caatc_first_available_variation_attributes($product);
    if (isset($choice[$name])) $args['selected'] = $choice[$name];
    return $args;
}, 20);

add_action('woocommerce_before_variations_form', static function () {
    global $product;
    if (!$product instanceof WC_Product_Variable) return;
    $options = caatc_get_options();
    if (empty($options['auto_select_variation']) && empty($options['enable_stock_display'])) return;
    $choice = caatc_first_available_variation_attributes($product);
    $parent_sold_out = !$product->is_in_stock();
    $reset = $parent_sold_out ? caatc_stock_label_parts($product, $options, true) : array('text' => '', 'kind' => '');
    $labels = wc_get_product_stock_status_options();
    echo '<span hidden class="caatc-variation-config" data-attributes="' . esc_attr(wp_json_encode($choice)) .
        '" data-in-stock-label="' . esc_attr($labels['instock'] ?? '') . '" data-out-of-stock-label="' . esc_attr($labels['outofstock'] ?? '') . '" data-stock="' . esc_attr(!empty($options['enable_stock_display']) ? $options['out_of_stock_behavior'] : '') .
        '" data-sold-out="' . esc_attr($parent_sold_out ? '1' : '0') . '" data-reset-label="' . esc_attr($reset['text']) . '" data-reset-icon="' . esc_attr(caatc_stock_icon_for_text($reset['text'], $reset['kind'])) . '" data-available="' . esc_attr($options['in_stock_text']) . '" data-unavailable="' . esc_attr($options['out_of_stock_text']) . '"></span>';
    wp_enqueue_script('caatc-variation-defaults', plugins_url('js/variation-defaults.js', CAATC_PLUGIN_FILE), array('jquery','wc-add-to-cart-variation'), CAATC_STATIC_ASSET_VERSION, true);
});

add_action('init', static function () {
    add_shortcode('caatc_stock_status', 'caatc_stock_status_shortcode');
}, 20);
function caatc_stock_status_shortcode() {
    ob_start();
    caatc_render_stock_status();
    return ob_get_clean();
}
add_action('woocommerce_single_product_summary', 'caatc_render_stock_status', 20);
function caatc_render_stock_status() {
    global $product;
    $options = caatc_get_options();
    if (!$product instanceof WC_Product || empty($options['enable_stock_display'])) return;
    caatc_enqueue_stock_icon_styles();
    $parts = $product->is_type('variable') && $product->is_in_stock() ? array('text' => '', 'kind' => '') : caatc_stock_label_parts($product, $options, true);
    $text = $parts['text'];
    $kind = caatc_stock_icon_for_text($text, $parts['kind']);
    echo '<div class="caatc-stock-status" data-product-id="' . esc_attr($product->get_id()) . '" role="status" aria-live="polite"' . ($text === '' ? ' hidden' : '') . '><p' . ($kind !== '' ? ' data-caatc-stock-icon="' . esc_attr($kind) . '"' : '') . '>' . esc_html($text) . '</p></div>';
}
