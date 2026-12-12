<?php
defined('ABSPATH') || exit;

use Automattic\WooCommerce\StoreApi\Utilities\QuantityLimits;

function caatc_side_cart_enabled() {
    return (caatc_get_options()['cart_display_mode'] ?? 'side_cart') === 'side_cart';
}

// WooCommerce still updates its header counter. The confirmation popup owns the add action.
add_action('wp', static function () {
    if (!function_exists('WC') || wp_doing_ajax() || is_wc_endpoint_url('order-pay') || is_wc_endpoint_url('order-received') || is_feed()) return;
    $options = caatc_get_options();
    $drawer = caatc_side_cart_enabled();
    $confirm = !empty($options['enable_popup']) && !is_cart() && !is_checkout()
        && 'yes' !== get_option('woocommerce_cart_redirect_after_add', 'no');
    if ($drawer || $confirm) {
        add_filter('render_block_data', static function ($block) use ($drawer, $options) {
            if (($block['blockName'] ?? '') !== 'woocommerce/mini-cart') return $block;
            $owns_add = empty($options['enable_conditional_script_loading']) || is_product() || is_shop()
                || is_product_taxonomy() || wp_script_is('caatc-frontend', 'enqueued');
            if ($drawer || $owns_add) {
                // Keep the counter and the configured header click, suppress just the extra on-add drawer.
                $block['attrs']['addToCartBehaviour'] = 'none';
            }
            return $block;
        });
    }
    if (!$drawer) return;
    add_action('wp_enqueue_scripts', static function () {
        $main = CAATC_PLUGIN_FILE;
        $options = caatc_get_options();
        $trigger = array(
            'cart_url' => wc_get_cart_url(),
            'checkout_url' => wc_get_checkout_url(),
            'is_porto' => caatc_is_porto_theme(),
            'open_label' => __('Open cart', 'cart-tools-for-woocommerce'),
            'selectors' => (string) apply_filters('caatc_side_cart_trigger_selectors', ''),
        );
        wp_enqueue_script('caatc-cart-trigger', plugins_url('js/cart-trigger.js', $main), array(), CAATC_SIDE_CART_SCRIPT_VERSION, false);
        wp_add_inline_script('caatc-cart-trigger', 'window.caatcCartTrigger = ' . wp_json_encode($trigger, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
        wp_enqueue_style('caatc-side-cart', plugins_url('css/side-cart.css', $main), array(), CAATC_SIDE_CART_ASSET_VERSION);
        $designer_css = caatc_designer_storefront_css('drawer', $options);
        if ($designer_css !== '') wp_add_inline_style('caatc-side-cart', $designer_css);
        if (!empty($options['show_side_cart_payment_icons'])) {
            caatc_enqueue_payment_icons_style();
        }
        wp_enqueue_script('caatc-side-cart', plugins_url('js/side-cart.js', $main), array('jquery', 'caatc-cart-trigger', 'wp-i18n'), CAATC_SIDE_CART_SCRIPT_VERSION, true);
        wp_set_script_translations('caatc-side-cart', 'cart-tools-for-woocommerce');
        $config = $trigger + array(
            'cart_skin' => $designer_css !== '' ? 'neutral' : $options['cart_skin'],
            'page_context' => is_cart() ? 'cart' : (is_checkout() ? 'checkout' : 'shop'),
            'read_url' => WC_AJAX::get_endpoint('caatc_side_read'),
            'change_url' => WC_AJAX::get_endpoint('caatc_side_change'),
            'nonce_url' => WC_AJAX::get_endpoint('caatc_side_nonce'),
            'nonce' => '',
            'shop_url' => wc_get_page_permalink('shop'),
        );
        wp_add_inline_script('caatc-side-cart', 'window.caatcSideCart = ' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    }, 1);
});

function caatc_side_cart_text($value) {
    return trim(html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function caatc_side_nonce_action() {
    return 'caatc_side_cart_' . WC()->session->get_customer_id();
}

function caatc_side_cart_context() {
    nocache_headers();
    if (!caatc_side_cart_enabled()) {
        wp_send_json_error(array('code' => 'disabled', 'message' => __('The side cart is disabled.', 'cart-tools-for-woocommerce')), 404);
    }
    if (!WC()->cart || !WC()->session) wc_load_cart();
    if (!WC()->cart || !WC()->session) {
        wp_send_json_error(array('code' => 'no_cart', 'message' => __('The cart is currently unavailable.', 'cart-tools-for-woocommerce')), 503);
    }
    return WC()->cart;
}

function caatc_side_removable($key) {
    if (!has_filter('woocommerce_cart_item_remove_link')) return true;
    $link = '<a class="remove" href="' . esc_url(wc_get_cart_remove_url($key)) . '">&times;</a>';
    return trim((string) apply_filters('woocommerce_cart_item_remove_link', $link, $key)) !== '';
}

// Stock and reservations belong to a managed product ID, which several variations or
// cart-item configurations can share. Cache holds only across rows of the same snapshot.
function caatc_side_stock_capacity($line, $quantities, &$held_by_owner = null) {
    $product = $line['data'];
    if (!$product->managing_stock() || $product->backorders_allowed()) return null;
    $stock = $product->get_stock_quantity();
    if (!is_numeric($stock)) return null;
    $owner = $product->get_stock_managed_by_id();
    if (!isset($held_by_owner[$owner])) {
        $draft = WC()->session ? (int) WC()->session->get('store_api_draft_order', 0) : 0;
        $held_by_owner[$owner] = function_exists('wc_get_held_stock_quantity') ? wc_get_held_stock_quantity($product, $draft) : 0;
    }
    $others = max(0, ($quantities[$owner] ?? $line['quantity']) - $line['quantity']);
    return max(0, (float) $stock - $held_by_owner[$owner] - $others);
}

function caatc_side_item_limits($line, $quantities, &$held_by_owner = null, $snapshot_cart = null, $snapshot_contents = null) {
    $product = $line['data'];
    $calculator = class_exists(QuantityLimits::class) ? new QuantityLimits() : null;
    if ($calculator && is_callable(array($calculator, 'get_cart_item_quantity_limits'))) {
        if ($snapshot_contents !== null) {
            $limits = Bullauge_Shopstart_Bestand::with_sidecart_quantities($snapshot_cart, $line, $quantities, $snapshot_contents, static function () use ($calculator, $line) {
                return $calculator->get_cart_item_quantity_limits($line);
            });
        } else {
            $limits = $calculator->get_cart_item_quantity_limits($line);
        }
    } else {
        $args = function_exists('wc_get_quantity_input_args') ? wc_get_quantity_input_args(array(), $product) : array();
        $limits = array(
            'minimum' => $args['min_value'] ?? $product->get_min_purchase_quantity(),
            'maximum' => $args['max_value'] ?? $product->get_max_purchase_quantity(),
            'multiple_of' => $args['step'] ?? apply_filters('woocommerce_quantity_input_step', 1, $product),
            'editable' => empty($args['readonly']) && !$product->is_sold_individually(),
        );
    }
    $max = $limits['maximum'];
    $limits['maximum'] = is_numeric($max) && $max >= 0 ? (float) $max : null;
    // A display hook can change the cart during this row. Validate the drawer's own cap against the updated cart, too.
    if ($snapshot_contents !== null && $snapshot_contents !== $snapshot_cart->cart_contents) {
        $quantities = $snapshot_cart->get_cart_item_quantities();
        $held_by_owner = array();
    }
    $remaining = caatc_side_stock_capacity($line, $quantities, $held_by_owner);
    if ($remaining !== null) {
        $maximum = min($limits['maximum'] ?? $remaining, $remaining);
        $step = $limits['multiple_of'];
        if (is_numeric($step) && $step > 0 && $maximum >= $limits['minimum']) {
            if ($calculator && is_callable(array($calculator, 'limit_to_multiple'))) {
                $maximum = $calculator->limit_to_multiple($maximum, $step, 'floor');
            } else {
                $maximum = $limits['minimum'] + floor(($maximum - $limits['minimum']) / $step + 0.0000001) * $step;
            }
        }
        $limits['maximum'] = $maximum >= $limits['minimum'] ? $maximum : 0;
    }
    return $limits;
}

/** Use Woo's calculated pre-coupon amounts, including prices set only during calculate_totals. */
function caatc_side_item_prices($cart, $line, $key) {
    $product = $line['data'];
    if (isset($line['line_subtotal']) && is_numeric($line['line_subtotal']) && $line['quantity'] > 0) {
        $row_amount = (float) $line['line_subtotal'];
        $tax = (float) ($line['line_subtotal_tax'] ?? 0);
        $inclusive = $cart->display_prices_including_tax();
        if ($inclusive) $row_amount += $tax;
        $unit = apply_filters('woocommerce_cart_product_price', wc_price($row_amount / $line['quantity']), $product);
        $total = wc_price($row_amount);
        if ($tax > 0 && $inclusive !== wc_prices_include_tax()) {
            $tax_label = $inclusive ? WC()->countries->inc_tax_or_vat() : WC()->countries->ex_tax_or_vat();
            $total .= ' <small class="tax_label">' . esc_html($tax_label) . '</small>';
        }
        $total = apply_filters('woocommerce_cart_product_subtotal', $total, $product, $line['quantity'], $cart);
    } else {
        $unit = $cart->get_product_price($product);
        $total = $cart->get_product_subtotal($product, $line['quantity']);
    }
    return array(
        'unit_price' => caatc_side_cart_text(apply_filters('woocommerce_cart_item_price', $unit, $line, $key)),
        'line_total' => caatc_side_cart_text(apply_filters('woocommerce_cart_item_subtotal', $total, $line, $key)),
    );
}

function caatc_side_cart_snapshot($cart) {
    // PHP shares the original array until a write. Keep it before requesting Woo's tally so later edits are detectable.
    $contents = is_callable(array('Bullauge_Shopstart_Bestand', 'with_sidecart_quantities'))
        && is_callable(array('Bullauge_Shopstart_Bestand', 'can_share_sidecart_quantities'))
        && is_array($cart->cart_contents ?? null) && Bullauge_Shopstart_Bestand::can_share_sidecart_quantities()
        ? $cart->cart_contents : null;
    $quantities = $cart->get_cart_item_quantities();
    $held_by_owner = array();
    $options = caatc_get_options();
    $items = array();
    foreach ($cart->get_cart() as $key => $line) {
        $product = $line['data'];
        if (!$product instanceof WC_Product || !$product->exists() || $line['quantity'] <= 0
            || !apply_filters('woocommerce_widget_cart_item_visible', true, $line, $key)) continue;
        $limits = caatc_side_item_limits($line, $quantities, $held_by_owner, $cart, $contents);
        $name = caatc_side_cart_text(apply_filters('woocommerce_cart_item_name', $product->get_name(), $line, $key));
        $url = apply_filters('woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink($line) : '', $line, $key);
        $image = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail') : '';
        $stock = !empty($options['stock_thresholds']) || ($options['stock_backorder_text'] ?? '') !== ''
            ? caatc_stock_label_parts($product, $options) : array('text' => '', 'kind' => '');
        $items[] = array(
            'key' => $key,
            'name' => $name,
            'url' => esc_url_raw($url, array('https','http')),
            'image' => esc_url_raw($image ?: wc_placeholder_img_src('woocommerce_thumbnail'), array('https','http')),
            'variation' => caatc_side_cart_text(wc_get_formatted_cart_item_data($line, true)),
            'quantity' => $line['quantity'],
            'min' => $limits['minimum'],
            'max' => $limits['maximum'],
            'step' => $limits['multiple_of'],
            'sold_individually' => $product->is_sold_individually() || !$limits['editable'],
            'removable' => caatc_side_removable($key),
            'stock_text' => $stock['text'],
            'stock_icon' => caatc_stock_icon_for_text($stock['text'], $stock['kind']),
        ) + caatc_side_item_prices($cart, $line, $key);
    }
    // Preserve the original gift integration. New extensions can use the public CAATC filter.
    $gift_notice = has_filter('bullauge_seitenwarenkorb_geschenkhinweis')
        ? apply_filters('bullauge_seitenwarenkorb_geschenkhinweis', array(), $cart) : array(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Existing gift-plugin filter.
    $snapshot = array(
        'count' => $cart->get_cart_contents_count(),
        'items' => $items,
        'gift_notice' => apply_filters('caatc_side_cart_gift_notice', $gift_notice, $cart),
        'subtotal' => caatc_side_cart_text($cart->get_cart_subtotal()),
        'cart_hash' => $cart->get_cart_hash(),
        'nonce' => wp_create_nonce(caatc_side_nonce_action()),
    );
    if (!empty($options['show_side_cart_payment_icons'])) {
        $snapshot['payment_icons_html'] = $snapshot['count'] > 0 ? caatc_payment_icons_html() : '';
    }
    return $snapshot;
}

add_action('wc_ajax_caatc_side_read', static function () {
    wp_send_json_success(caatc_side_cart_snapshot(caatc_side_cart_context()));
});
add_action('wc_ajax_caatc_side_nonce', static function () {
    caatc_side_cart_context();
    wp_send_json_success(array('nonce' => wp_create_nonce(caatc_side_nonce_action())));
});

function caatc_side_validate_change($cart, $line, $key, $quantity) {
    $product = $line['data'];
    if ($quantity == 0) {
        if (!caatc_side_removable($key)) return __('This item can only be removed along with its associated product.', 'cart-tools-for-woocommerce');
    } else {
        if (!$product->is_purchasable() || !$product->is_in_stock()) return __('This item is currently unavailable.', 'cart-tools-for-woocommerce');
        $quantities = $cart->get_cart_item_quantities();
        if ($product->is_sold_individually()) return __('The quantity for this item is fixed.', 'cart-tools-for-woocommerce');
        $validator = class_exists(QuantityLimits::class) ? new QuantityLimits() : null;
        if ($validator && is_callable(array($validator, 'validate_cart_item_quantity'))
            && is_callable(array($validator, 'get_cart_item_quantity_limits'))) {
            // WC's validator allows some changes within a read-only limit. Honor
            // the cart's editable flag too when an extension defines one.
            if (has_filter('woocommerce_store_api_product_quantity_editable')) {
                $limits = $validator->get_cart_item_quantity_limits($line);
                if (!$limits['editable']) return __('The quantity for this item is fixed.', 'cart-tools-for-woocommerce');
            }
            $remaining = caatc_side_stock_capacity($line, $quantities);
            if ($remaining !== null && $quantity > $remaining) return __('The requested quantity is currently out of stock.', 'cart-tools-for-woocommerce');
            $valid = $validator->validate_cart_item_quantity($quantity, $line);
            if (is_wp_error($valid)) return caatc_side_cart_text($valid->get_error_message());
        } else {
            $limits = caatc_side_item_limits($line, $quantities);
            if (!$limits['editable']) return __('The quantity for this item is fixed.', 'cart-tools-for-woocommerce');
            if ($quantity < $limits['minimum'] || ($limits['maximum'] !== null && $quantity > $limits['maximum'])) {
                return __('The selected quantity is unavailable for this item.', 'cart-tools-for-woocommerce');
            }
            if (is_numeric($limits['multiple_of']) && $limits['multiple_of'] > 0) {
                $steps = ($quantity - $limits['minimum']) / $limits['multiple_of'];
                if (abs($steps - round($steps)) > 0.000001) return __('Choose one of the quantities offered.', 'cart-tools-for-woocommerce');
            }
        }
    }
    $saved_notices = wc_get_notices();
    if (!apply_filters('woocommerce_update_cart_validation', true, $key, $line, $quantity)) {
        $errors = wc_get_notices('error');
        $message = count($errors) > count($saved_notices['error'] ?? array()) ? end($errors)['notice'] : __('This change is unavailable for this item.', 'cart-tools-for-woocommerce');
        wc_set_notices($saved_notices);
        return caatc_side_cart_text($message);
    }
    return '';
}

add_action('wc_ajax_caatc_side_change', static function () {
    $cart = caatc_side_cart_context();
    if (!caatc_is_post_request()) {
        wp_send_json_error(array('code' => 'method', 'message' => __('Changes require a POST request.', 'cart-tools-for-woocommerce')), 405);
    }
    $nonce = caatc_post_token('nonce');
    if ('' === $nonce || !wp_verify_nonce($nonce, caatc_side_nonce_action())) {
        wp_send_json_error(array('code' => 'expired_nonce', 'message' => __('Please reopen your cart.', 'cart-tools-for-woocommerce')), 403);
    }
    // Exact lookup in this session's cart supports opaque keys supplied by extensions.
    $key = isset($_POST['key']) && is_string($_POST['key']) ? wp_unslash($_POST['key']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by get_cart_item() below.
    $raw = caatc_post_token('quantity');
    $base = caatc_post_token('base_quantity');
    if (!is_string($key) || $key === ''
        || !is_string($raw) || !is_numeric($raw) || !is_finite((float) $raw) || (float) $raw < 0
        || !is_string($base) || !is_numeric($base) || !is_finite((float) $base)) {
        wp_send_json_error(array('code' => 'invalid_input', 'message' => __('Check the cart item and its quantity.', 'cart-tools-for-woocommerce')), 400);
    }
    $quantity = wc_stock_amount($raw);
    if ((float) $quantity !== (float) $raw || ($quantity == 0 && !preg_match('/^0+(?:\.0+)?$/D', $raw))) {
        wp_send_json_error(array('code' => 'invalid_quantity', 'message' => __('This quantity increment is unavailable.', 'cart-tools-for-woocommerce')), 400);
    }
    // WooCommerce extensions may use their own opaque cart item keys.
    $line = $cart->get_cart_item($key);
    if (!$line || (float) $line['quantity'] !== (float) $base) {
        wp_send_json_error(array('code' => 'stale_cart', 'message' => __('Your cart has changed.', 'cart-tools-for-woocommerce'), 'cart' => caatc_side_cart_snapshot($cart)), 409);
    }
    if ((float) $line['quantity'] !== (float) $quantity) {
        try {
            $message = caatc_side_validate_change($cart, $line, $key, $quantity);
        } catch (Exception $error) {
            $message = caatc_side_cart_text($error->getMessage()) ?: __('The quantity could not be changed.', 'cart-tools-for-woocommerce');
        }
        if ($message !== '') {
            wp_send_json_error(array('code' => 'invalid_quantity', 'message' => $message, 'cart' => caatc_side_cart_snapshot($cart)), 400);
        }
        $changed = $quantity == 0 ? $cart->remove_cart_item($key) : $cart->set_quantity($key, $quantity);
        if (!$changed) {
            wp_send_json_error(array('code' => 'change_failed', 'message' => __('The cart item could not be updated.', 'cart-tools-for-woocommerce'), 'cart' => caatc_side_cart_snapshot($cart)), 409);
        }
        if ($quantity == 0) {
            do_action('internal_woocommerce_cart_item_removed_from_user_request', $key, $cart); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce Store API removal notification.
            $draft_id = (int) WC()->session->get('store_api_draft_order', 0);
            if ($draft_id && function_exists('wc_release_stock_for_order')) wc_release_stock_for_order($draft_id);
        } else {
            do_action('internal_woocommerce_cart_item_updated_from_user_request', $key, $quantity, $line['quantity'], $cart); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce Store API quantity-change notification.
        }
    }
    $result = caatc_side_cart_snapshot($cart);
    $result['fragments'] = caatc_build_cart_fragments(caatc_get_options()['fragment_mode'], caatc_post_token('fragment_mode'));
    wp_send_json_success($result);
});
