<?php
defined('ABSPATH') || exit;

/** Use the currency and number formatting used in the current WooCommerce cart. */
function caatc_money_text($amount) {
    return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function caatc_free_shipping_hint($cart, $package) {
    // Custom eligibility rules make a threshold-only estimate unreliable.
    if (has_filter('woocommerce_shipping_free_shipping_is_available')) return '';
    foreach ($package['rates'] as $rate) {
        if ($rate->get_method_id() === 'free_shipping') return '';
    }
    $zone = WC_Shipping_Zones::get_zone_matching_package($package);
    $gaps = array();
    foreach ($zone->get_shipping_methods(true) as $method) {
        if (get_class($method) !== 'WC_Shipping_Free_Shipping' || !in_array($method->requires, array('min_amount','either'), true)) continue;
        // An extension can impose conditions beyond the configured minimum.
        if (has_filter('woocommerce_shipping_free_shipping_is_available')) continue;
        $subtotal = $cart->get_displayed_subtotal();
        if ($method->ignore_discounts === 'no') {
            $subtotal -= $cart->get_discount_total();
            if ($cart->display_prices_including_tax()) $subtotal -= $cart->get_discount_tax();
        }
        $gap = round((float)$method->min_amount - round($subtotal, wc_get_price_decimals()), wc_get_price_decimals());
        if ($gap > 0) $gaps[] = $gap;
    }
    /* translators: %s: Amount still required for free shipping, including currency. */
    return $gaps ? sprintf(__('Spend %s more to reach the free shipping threshold.', 'cart-tools-for-woocommerce'), caatc_money_text(min($gaps))) : '';
}

/** Read the chosen rates and totals from the same calculation that updated the cart. */
function caatc_popup_cart_summary($cart) {
    $total = (float)$cart->get_total('edit');
    $shipping = (float)$cart->get_shipping_total() + (float)$cart->get_shipping_tax();
    $summary = array(
        'shipping' => __('No shipping required', 'cart-tools-for-woocommerce'),
        'total_label' => __('Total', 'cart-tools-for-woocommerce'),
        'total' => caatc_money_text($total),
        'hint' => '',
    );
    if (!$cart->needs_shipping()) {
        // WooCommerce also returns false when a shop has no shipping methods configured.
        $physical = false;
        foreach ($cart->get_cart() as $line) {
            if ($line['data']->needs_shipping()) { $physical = true; break; }
        }
        if (!$physical) return $summary;
        $summary['shipping'] = __('Check shipping at checkout', 'cart-tools-for-woocommerce');
        $summary['total_label'] = __('Total before shipping', 'cart-tools-for-woocommerce');
        $summary['total'] = caatc_money_text(max(0,$total - $shipping));
        return $summary;
    }
    $customer = $cart->get_customer();
    $address_known = $customer && $customer->get_shipping_country() && (
        $customer->has_calculated_shipping() ||
        (method_exists($customer, 'has_full_shipping_address') ? $customer->has_full_shipping_address() : $customer->get_shipping_postcode() !== '')
    );
    $packages = WC()->shipping()->get_packages();
    $chosen = WC()->session->get('chosen_shipping_methods', array());
    $labels = array();
    if ($address_known && $packages) {
        foreach ($packages as $key => $package) {
            $rate = $package['rates'][$chosen[$key] ?? ''] ?? null;
            if (!$rate) break;
            $labels[] = wp_strip_all_tags($rate->get_label());
        }
        if (count($labels) === count($packages)) {
            $summary['shipping'] = caatc_money_text($shipping);
            $summary['method'] = implode(', ',array_unique($labels));
            if ($shipping > 0 && count($packages) === 1) $summary['hint'] = caatc_free_shipping_hint($cart, reset($packages));
            return $summary;
        }
    }
    $summary['shipping'] = $address_known ? __('Check the shipping method at checkout', 'cart-tools-for-woocommerce') : __('Calculated after you enter a shipping address', 'cart-tools-for-woocommerce');
    $summary['total_label'] = __('Total before shipping', 'cart-tools-for-woocommerce');
    $summary['total'] = caatc_money_text(max(0,$total - $shipping));
    return $summary;
}

/** One row per successful cart with popup; periods are grouped by first popup day. */
function caatc_install_popup_carts() {
    if (get_option('caatc_popup_cart_schema') === '2') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'caatc_popup_carts';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
cart_token char(36) NOT NULL,
first_day date NOT NULL,
variant varchar(12) NOT NULL DEFAULT 'standard',
completed_order bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (cart_token),
KEY first_day (first_day)
) {$charset};");
    if (caatc_stats_table_exists($table)) update_option('caatc_popup_cart_schema','2',false);
}
add_action('woocommerce_loaded','caatc_install_popup_carts',2);

function caatc_record_popup_cart($split = false, $proposed = '', $options = null) {
    global $wpdb;
    $options = $options ?? caatc_get_options();
    $detailed = ($options['local_statistics_mode'] ?? 'off') === 'detailed';
    if ( ( ! $split && ! $detailed ) || ! caatc_visitor_has_consent( 'statistics' ) ) return 'standard';
    $session = WC()->session;
    $variant = $session->get('caatc_popup_variant');
    if (!in_array($variant, array('standard', 'new', 'previous'), true)) {
        $variant = 'standard';
        if ($split) {
            $variant = in_array($proposed, array('new', 'previous'), true) ? $proposed : (wp_rand(0, 1) ? 'new' : 'previous');
        }
        if ($split || $detailed) $session->set('caatc_popup_variant', $variant);
    }
    if (!$detailed) return $variant;

    $generation = $options['statistics_reset_generation'] ?? 'initial';
    $recorded = $session->get('caatc_popup_recorded_generation');
    $token = $session->get('caatc_consented_cart_token');
    if ($token && $recorded === $generation) return $variant;
    // Keep pre-upgrade tokens when there has been no reset. A reset starts a fresh cohort.
    if (!$token || $session->get('caatc_popup_token_generation', 'initial') !== $generation) {
        $token = wp_generate_uuid4();
        $session->set('caatc_consented_cart_token', $token);
        $session->set('caatc_popup_token_generation', $generation);
        $session->__unset('caatc_popup_recorded_generation');
    }
    $inserted = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (cart_token,first_day,variant) VALUES (%s,%s,%s)', $wpdb->prefix . 'caatc_popup_carts', $token, current_datetime()->format('Y-m-d'), $variant)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A unique token and INSERT IGNORE deduplicate concurrent confirmations.
    if ($inserted !== false) {
        $session->set('caatc_popup_recorded_generation', $generation);
    }
    return $variant;
}

function caatc_clear_popup_cart() {
    if (WC()->session) {
        WC()->session->__unset('caatc_consented_cart_token');
        WC()->session->__unset('caatc_popup_cart_token');
        WC()->session->__unset('caatc_popup_variant');
        WC()->session->__unset('caatc_popup_recorded_generation');
        WC()->session->__unset('caatc_popup_token_generation');
    }
}
add_action('woocommerce_cart_emptied','caatc_clear_popup_cart');
add_action('woocommerce_cart_item_removed', static function($key,$cart) {
    if ($cart->is_empty()) caatc_clear_popup_cart();
},10,2);

function caatc_tag_popup_order($order) {
    if (!WC()->session) return;
    $options = caatc_get_options();
    if ( ( $options['local_statistics_mode'] ?? 'off' ) !== 'detailed' || ! caatc_visitor_has_consent( 'statistics' ) ) {
        $order->delete_meta_data( '_caatc_consented_cart_token' );
        return;
    }
    $token = WC()->session->get('caatc_consented_cart_token');
    $generation = $options['statistics_reset_generation'] ?? 'initial';
    if (WC()->session->get('caatc_popup_recorded_generation', 'initial') !== $generation) $token = '';
    if ($token) $order->update_meta_data('_caatc_consented_cart_token',$token);
    else $order->delete_meta_data('_caatc_consented_cart_token');
}
add_action('woocommerce_checkout_create_order','caatc_tag_popup_order');
add_action('woocommerce_store_api_checkout_update_order_from_request','caatc_tag_popup_order');

add_action('woocommerce_order_status_completed',static function($id,$order=null) {
    global $wpdb;
    if ((caatc_get_options()['local_statistics_mode'] ?? 'off') !== 'detailed') return;
    $order = $order ?: wc_get_order($id);
    $token = $order ? $order->get_meta('_caatc_consented_cart_token') : '';
    if (!$token) return;
    $wpdb->update($wpdb->prefix . 'caatc_popup_carts', array('completed_order' => $id), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Conditional write on a plugin-owned cart token.
        array('cart_token' => $token, 'completed_order' => 0), array('%d'), array('%s', '%d'));
},10,2);

/** One aggregate supplies the total and both A/B variants for this admin report. */
function caatc_popup_cart_report($days) {
    global $wpdb;
    $table = $wpdb->prefix . 'caatc_popup_carts';
    $days = absint($days);
    if ($days) {
        $first = current_datetime()->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One live report, restricted by the indexed first day.
            'SELECT variant, COUNT(*) AS carts, COUNT(NULLIF(completed_order,0)) AS orders FROM %i WHERE first_day >= %s GROUP BY variant',
            $table, $first
        ), ARRAY_A);
    } else {
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The live grouped query replaces three full-table counts.
            'SELECT variant, COUNT(*) AS carts, COUNT(NULLIF(completed_order,0)) AS orders FROM %i GROUP BY variant', $table
        ), ARRAY_A);
    }
    if ($wpdb->last_error || !is_array($rows)) return null;
    $total = array('carts' => 0, 'orders' => 0);
    $variants = array();
    foreach ($rows as $row) {
        $variants[$row['variant']] = array('carts' => $row['carts'], 'orders' => $row['orders']);
        $total['carts'] += (int) $row['carts'];
        $total['orders'] += (int) $row['orders'];
    }
    return array('total' => $total, 'variants' => $variants);
}

/** Keep the single-variant accessor available to existing integrations. */
function caatc_popup_cart_stats($days, $variant = '') {
    $report = caatc_popup_cart_report($days);
    if (null === $report) return null;
    return '' === $variant ? $report['total'] : ($report['variants'][$variant] ?? array('carts' => 0, 'orders' => 0));
}

/** Retrieve current WooCommerce totals after a native block mutation, without adding another item. */
add_action('wc_ajax_caatc_block_summary', static function () {
    nocache_headers();
    if ( ! caatc_is_post_request() ) {
        wp_send_json_error(array(), 405);
    }
    $options = caatc_get_options();
    $cart = WC()->cart;
    if (empty($options['enable_popup']) || !$cart) {
        wp_send_json_error(array(), 404);
    }
    $variant = 'standard';
    // The session's conversion cohort is recorded once, just as it is for classic confirmations.
    $proposed = caatc_post_token('popup_variant');
    if (!$cart->is_empty() && '' !== caatc_post_token('nonce')
        && in_array($proposed, array('standard', 'new', 'previous'), true)
        && check_ajax_referer('caatc_cart_action', 'nonce', false)) {
        $variant = caatc_record_popup_cart(!empty($options['test_popup_layout']), $proposed, $options);
    }
    $receipt = array('popup_variant' => $variant);
    if ($variant !== 'previous') $receipt['popup_summary'] = caatc_popup_cart_summary($cart);
    $id = caatc_post_integer('product_id', 1);
    if ($id) {
        // A parent can have multiple variations or personalized lines in the cart.
        // Without a unique, visible match the receipt stays at cart level.
        $product = null;
        $parent_id = 0;
        foreach ($cart->get_cart() as $key => $line) {
            if ((int) $line['product_id'] !== $id && (int) ($line['variation_id'] ?? 0) !== $id) continue;
            if (!apply_filters('woocommerce_widget_cart_item_visible', true, $line, $key)) continue;
            if ($product) {
                $product = null;
                break;
            }
            $product = $line['data'];
            $parent_id = (int) $line['product_id'];
        }
        if ($product instanceof WC_Product) {
            $receipt['product_id'] = $parent_id;
            $receipt['product_name'] = $product->get_name();
            $receipt['product_image_url'] = wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail') ?: '';
            if (!empty($options['enable_recommendations'])) {
                $receipt['recommendation_token'] = wp_create_nonce('caatc_popup_recs_' . $parent_id);
            }
        }
    }
    wp_send_json_success($receipt);
});
