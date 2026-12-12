<?php
/** Add the popup receipt to the same response as a native WooCommerce loop purchase. */
defined('ABSPATH') || exit;

function caatc_prepare_loop_popup(array $options, callable $queue_statistic) {
    $ticket = caatc_post_token('caatc_loop_ticket');
    $variant = caatc_post_token('caatc_loop_variant');
    if (false === caatc_post_integer('product_id', 1)
        || !preg_match('/^[1-9][0-9]{0,15}$/D', $ticket)
        || (strlen($ticket) === 16 && strcmp($ticket, '9007199254740991') > 0)
        || !in_array($variant, array('standard', 'new', 'previous'), true)) {
        return;
    }
    $receipt = new CAATC_Loop_Popup($ticket, $variant, $options, $queue_statistic);
    $receipt->listen();
}

final class CAATC_Loop_Popup {
    private $ticket;
    private $variant;
    private $options;
    private $queue_statistic;
    private $line;
    private $can_record = false;

    public function __construct($ticket, $variant, $options, callable $queue_statistic) {
        $this->ticket = $ticket;
        $this->variant = $variant;
        $this->options = $options;
        $this->queue_statistic = $queue_statistic;
    }

    public function listen() {
        // Cached clients still get their receipt when WooCommerce confirms the purchase.
        $nonce = caatc_post_token('caatc_loop_nonce');
        $this->can_record = '' !== $nonce && wp_verify_nonce($nonce, 'caatc_cart_action');
        if ($this->can_record) {
            $this->count('add_attempts');
        }
        add_action('woocommerce_add_to_cart', array($this, 'capture_line'), 1, 4);
        add_action('woocommerce_ajax_added_to_cart', array($this, 'confirm'), PHP_INT_MAX);
    }

    private function count($event) {
        if (($this->options['local_statistics_mode'] ?? 'off') !== 'off') {
            call_user_func($this->queue_statistic, $event);
        }
    }

    /** Gifts, nested carts and unrelated fragment renders can fire the same hooks inside the purchase. */
    private function in_native_handler() {
        global $wp_current_filter;
        $parent = count($wp_current_filter) - 2;
        return $parent >= 0 && $wp_current_filter[$parent] === 'wc_ajax_add_to_cart';
    }

    public function capture_line($key, $product_id, $quantity, $variation_id) {
        if ($this->in_native_handler()) {
            // A repeat purchase merges into the existing key. Keep the quantity of this addition.
            $this->line = array('key' => $key, 'product_id' => (int)$product_id,
                'item_id' => (int)($variation_id ?: $product_id), 'quantity' => $quantity);
        }
    }

    public function confirm($product_id) {
        if (!$this->in_native_handler() || !$this->line || $this->line['product_id'] !== (int)$product_id) {
            return;
        }
        remove_action('woocommerce_add_to_cart', array($this, 'capture_line'), 1);
        remove_action('woocommerce_ajax_added_to_cart', array($this, 'confirm'), PHP_INT_MAX);
        if ($this->can_record) {
            $this->count('button_add_to_cart');
        }
        add_filter('woocommerce_add_to_cart_fragments', array($this, 'add_fragment'), PHP_INT_MAX);
    }

    public function add_fragment($fragments) {
        if (!$this->in_native_handler()) return $fragments;
        remove_filter('woocommerce_add_to_cart_fragments', array($this, 'add_fragment'), PHP_INT_MAX);
        $cart = WC()->cart;
        $line = $cart->get_cart_item($this->line['key']);
        $product = $line['data'] ?? null;
        if (!$product instanceof WC_Product) return $fragments;

        $variant = $this->can_record
            ? caatc_record_popup_cart(!empty($this->options['test_popup_layout']), $this->variant, $this->options)
            : 'standard';
        $image_id = $product->get_image_id();
        $product_id = $this->line['product_id'];
        $data = array(
            'ticket' => $this->ticket,
            'product_id' => $product_id,
            'item_id' => $this->line['item_id'],
            'quantity' => $this->line['quantity'],
            'product_name' => $product->get_name(),
            'product_image_url' => $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '',
            'popup_variant' => $variant,
            'popup_summary' => $variant !== 'previous' ? caatc_popup_cart_summary($cart) : null,
            'recommendation_token' => !empty($this->options['enable_recommendations']) ? wp_create_nonce('caatc_popup_recs_' . $product_id) : '',
        );
        $json = wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($json !== false) {
            $fragments['#caatc-loop-confirmation'] = '<template id="caatc-loop-confirmation">' . esc_html($json) . '</template>';
        }
        return $fragments;
    }
}
