<?php
defined('ABSPATH') || exit;

/** Resolve the actual stock independently of the merchant's choice of words. */
function caatc_stock_label_parts($product, $options, $with_default = false) {
    if (!$product instanceof WC_Product || empty($options['enable_stock_display'])) return array('text' => '', 'kind' => '');

    // View getters on a variation already include stock managed by its parent.
    $quantity = $product->managing_stock() ? $product->get_stock_quantity() : null;
    $known = is_numeric($quantity) && is_finite((float) $quantity);
    $message = '';
    if ($product->is_on_backorder(1)) {
        $kind = 'backorder';
        $message = $options['stock_backorder_text'] ?? '';
        $fallback = __('Available on backorder', 'cart-tools-for-woocommerce');
    } else {
        $in_stock = $product->is_in_stock();
        $empty_stock = !$in_stock || ($known && $quantity <= 0 && !$product->backorders_allowed());
        $kind = $empty_stock ? 'out' : ($product->get_stock_status() === 'instock' ? 'available' : 'info');
        $labels = wc_get_product_stock_status_options();
        $fallback = $empty_stock ? ($labels['outofstock'] ?? '') : ($labels['instock'] ?? '');
        $first_positive = true;
        foreach (($options['stock_thresholds'] ?? array()) as $rule) {
            $maximum = (int) $rule['max'];
            if ($empty_stock ? $maximum === 0 : ($known && $quantity > 0 && $quantity <= $maximum)) {
                $message = $rule['text'];
                if (!$empty_stock) $kind = $first_positive ? 'low' : 'quantity';
                break;
            }
            if ($maximum > 0) $first_positive = false;
        }
    }
    if (strpos($message, '{bestand}') !== false) {
        if ($known) {
            $formatted = wc_format_stock_quantity_for_display($quantity, $product);
            if ((string) $formatted === (string) $quantity) $formatted = wc_format_localized_decimal($formatted);
            $message = str_replace('{bestand}', wp_strip_all_tags((string) $formatted), $message);
        } else {
            $message = '';
        }
    }
    return array('text' => $message !== '' || !$with_default ? $message : $fallback, 'kind' => $kind);
}

function caatc_stock_threshold_message($product, $options = null) {
    $options = $options ?? caatc_get_options();
    if (empty($options['stock_thresholds']) && ($options['stock_backorder_text'] ?? '') === '') return '';
    return caatc_stock_label_parts($product, $options)['text'];
}

function caatc_standalone_stock_message($product, $options) {
    return caatc_stock_label_parts($product, $options, true)['text'];
}

/** Already-decorated labels keep the shop's icon, text and punctuation verbatim. */
function caatc_stock_icon_for_text($text, $kind) {
    $plain = trim(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($plain === '' || preg_match('/(?:^[\s\p{Z}]*[\p{So}\p{Sk}]|[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]|[0-9#*]\x{FE0F}?\x{20E3})/u', $plain)) return '';
    return $kind;
}

function caatc_enqueue_stock_icon_styles() {
    wp_enqueue_style('caatc-stock-icons', plugins_url('css/stock-icons.css', CAATC_PLUGIN_FILE), array(), CAATC_STATIC_ASSET_VERSION);
}

/** Preserve Woo's markup and its accessible text. CSS supplies a decorative, silent icon. */
function caatc_mark_stock_html($html, $kind, $interactive = false) {
    if ($html === '' || !class_exists('WP_HTML_Tag_Processor')) return $html;
    if (preg_match('/<(?:svg|img|i)(?:\s|>)/i', $html)) return $html;
    $tags = new WP_HTML_Tag_Processor($html);
    if (!$tags->next_tag()) return $html;
    if ($tags->has_class('wc-block-components-product-stock-indicator--out-of-stock')) $kind = 'out';
    $kind = caatc_stock_icon_for_text($html, $kind);
    if ($kind !== '') $tags->set_attribute('data-caatc-stock-icon', $kind);
    else $tags->remove_attribute('data-caatc-stock-icon');
    if ($interactive && $tags->get_attribute('data-wp-text') === 'state.productInContext.stock_availability.text') {
        $tags->set_attribute('data-wp-bind--data-caatc-stock-icon', 'state.productInContext.extensions.caatc_stock.icon');
    }
    return $tags->get_updated_html();
}

function caatc_register_stock_messages() {
    $options = caatc_get_options();
    if (empty($options['enable_stock_display'])) return;

    add_action('wp_enqueue_scripts', static function () {
        $post = get_queried_object();
        $side_cart = wp_style_is('caatc-side-cart', 'enqueued');
        if (is_product() || $side_cart || ($post instanceof WP_Post && has_shortcode($post->post_content, 'caatc_stock_status'))) {
            caatc_enqueue_stock_icon_styles();
        }
    });

    add_filter('woocommerce_available_variation', static function ($data, $parent, $variation) use ($options) {
        $parts = caatc_stock_label_parts($variation, $options);
        $message = $parts['text'];
        if ($message === '' && empty($data['availability_html']) && $parts['kind'] === 'backorder') $message = __('Available on backorder', 'cart-tools-for-woocommerce');
        if ($message !== '') $data['caatc_stock_message'] = $message;
        $data['caatc_stock_icon'] = $parts['kind'];
        if (!empty($data['availability_html'])) $data['availability_html'] = caatc_mark_stock_html($data['availability_html'], $parts['kind']);
        return $data;
    }, 20, 3);
    add_filter('woocommerce_get_stock_html', static function ($html, $product) use ($options) {
        // Variation HTML is marked once in Woo's variation serializer (also used by its AJAX endpoint).
        if ($html === '' || $product->is_type('variation') || !is_product()) return $html;
        return caatc_mark_stock_html($html, caatc_stock_label_parts($product, $options)['kind']);
    }, 20, 2);

    // Reuse the already-computed availability in the block and in its native
    // Store API hydration. An icon change never triggers another inventory request.
    $rest_contexts = array();
    $store_icons = array();
    add_filter('rest_request_before_callbacks', static function ($response, $handler, $request) use (&$rest_contexts) {
        $rest_contexts[] = (bool) preg_match('~^/wc/store/(?:v[0-9]+/)?products(?:/[0-9]+)?/?$~D', $request->get_route());
        return $response;
    }, 1, 3);
    add_filter('rest_request_after_callbacks', static function ($response) use (&$rest_contexts) {
        array_pop($rest_contexts);
        return $response;
    }, PHP_INT_MAX);
    $register_extension = static function () use (&$store_icons) {
        if (!function_exists('woocommerce_store_api_register_endpoint_data')) return;
        woocommerce_store_api_register_endpoint_data(array(
            'endpoint' => 'product',
            'namespace' => 'caatc_stock',
            'schema_callback' => static function () {
                return array('icon' => array('type' => 'string', 'readonly' => true, 'description' => 'Decorative stock indicator.'));
            },
            'data_callback' => static function ($product) use (&$store_icons) {
                return array('icon' => $store_icons[$product->get_id()] ?? '');
            },
            'schema_type' => ARRAY_A,
        ));
    };
    if (did_action('woocommerce_blocks_loaded')) $register_extension();
    else add_action('woocommerce_blocks_loaded', $register_extension);

    $block_override = null;
    $block_kind = '';
    add_filter('woocommerce_get_availability_text', static function ($original, $product) use (&$rest_contexts, &$store_icons, &$block_override, &$block_kind, $options) {
        $stock_block = class_exists('WP_Block_Supports', false) && (WP_Block_Supports::$block_to_render['blockName'] ?? '') === 'woocommerce/product-stock-indicator';
        $store = end($rest_contexts);
        if (!$stock_block && !$store) return $original;
        $parts = caatc_stock_label_parts($product, $options);
        $message = $parts['text'];
        $text = $message !== '' ? $message : $original;
        if ($store) $store_icons[$product->get_id()] = caatc_stock_icon_for_text($text, $parts['kind']);
        if ($stock_block) {
            $block_kind = $parts['kind'];
            $block_override = null;
            // Patched Woo labels on positive stock with backorder notification still use the existing wrapper.
            if ($message !== '' && $product->is_in_stock() && $product->backorders_require_notification() && $product->get_stock_quantity() > 0) {
                // Match the exact translation used by the native WooCommerce stock indicator.
                $native = sprintf(
                    /* translators: %d: Number of units left in stock. */
                    __('%d left in stock', 'woocommerce'), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce owns the string being matched.
                    $product->get_stock_quantity()
                );
                $block_override = array($native, $message);
            }
        }
        return $text;
    }, 20, 2);
    add_filter('render_block_woocommerce/product-stock-indicator', static function ($html) use (&$block_override, &$block_kind) {
        if ($block_override !== null) {
            list($native, $message) = $block_override;
            $html = str_replace('>' . wp_kses_post($native) . '</div>', '>' . esc_html($message) . '</div>', $html);
        }
        $block_override = null;
        $marked = caatc_mark_stock_html($html, $block_kind, true);
        $block_kind = '';
        if ($marked !== $html) caatc_enqueue_stock_icon_styles();
        return $marked;
    });
}
add_action('init', static function () {
    if (class_exists('WooCommerce')) caatc_register_stock_messages();
}, 5);
