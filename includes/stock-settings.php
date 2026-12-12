<?php
defined('ABSPATH') || exit;

/** Validate a complete replacement before the settings array is saved. */
function caatc_validate_stock_rules($rows) {
    if (!is_array($rows) || array_values($rows) !== $rows) {
        return new WP_Error('stock_rules', __('The stock rules could not be read. Please reload the settings.', 'cart-tools-for-woocommerce'));
    }
    $rules = array();
    foreach ($rows as $index => $row) {
        $number = $index + 1;
        $value = is_array($row) ? ($row['max'] ?? null) : null;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            /* translators: %d: Rule row number. */
            return new WP_Error('stock_max', sprintf(__('Row %d: Enter a whole number of zero or greater for the upper limit.', 'cart-tools-for-woocommerce'), $number));
        }
        $digits = ltrim((string) $value, '0');
        $max = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT);
        if ($max === false) {
            /* translators: %d: Rule row number. */
            return new WP_Error('stock_max', sprintf(__('Row %d: The upper limit is too large.', 'cart-tools-for-woocommerce'), $number));
        }
        $message = isset($row['text']) && is_string($row['text']) ? trim(sanitize_text_field($row['text'])) : '';
        if ($message === '') {
            /* translators: %d: Rule row number. */
            return new WP_Error('stock_text', sprintf(__('Row %d: Enter the text to display.', 'cart-tools-for-woocommerce'), $number));
        }
        if (isset($rules[$max])) {
            /* translators: %1$d: Rule row number, %2$d: Stock upper limit. */
            return new WP_Error('stock_duplicate', sprintf(__('Row %1$d: The upper limit %2$d is already in use.', 'cart-tools-for-woocommerce'), $number, $max));
        }
        $rules[$max] = array('max' => $max, 'text' => $message);
    }
    ksort($rules, SORT_NUMERIC);
    return array_values($rules);
}

function caatc_render_stock_rule_row($max = '', $text = '') {
    ?>
    <tr>
        <td><input class="small-text caatc-stock-max" type="text" inputmode="numeric" pattern="[0-9]+" required aria-label="<?php esc_attr_e('Stock up to and including', 'cart-tools-for-woocommerce'); ?>" value="<?php echo esc_attr($max); ?>"></td>
        <td><input class="regular-text caatc-stock-text" type="text" required aria-label="<?php esc_attr_e('Stock rule display text', 'cart-tools-for-woocommerce'); ?>" value="<?php echo esc_attr($text); ?>"></td>
        <td><button type="button" class="button-link-delete caatc-remove-stock-rule"><?php esc_html_e('Remove', 'cart-tools-for-woocommerce'); ?></button></td>
    </tr>
    <?php
}

function caatc_render_stock_settings($options) {
    ?>
    <tr>
        <th scope="row"><?php esc_html_e('Stock messages by quantity', 'cart-tools-for-woocommerce'); ?></th>
        <td>
            <p class="description"><?php esc_html_e('For a known positive stock level, the lowest matching upper limit applies. For example, limits of 2 and 5 apply to 1–2 and 3–5 units respectively. Above the highest limit, the usual stock message appears.', 'cart-tools-for-woocommerce'); ?></p>
            <p class="description"><?php esc_html_e('A limit of 0 applies to out-of-stock items. Backorders have their own message. Use {bestand} to display the actual quantity. When the quantity is unknown, WooCommerce shows its usual stock message.', 'cart-tools-for-woocommerce'); ?></p>
            <table class="widefat striped caatc-stock-table" aria-label="<?php esc_attr_e('Stock rules', 'cart-tools-for-woocommerce'); ?>">
                <thead><tr><th scope="col"><?php esc_html_e('Up to and including', 'cart-tools-for-woocommerce'); ?></th><th scope="col"><?php esc_html_e('Display text', 'cart-tools-for-woocommerce'); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e('Action', 'cart-tools-for-woocommerce'); ?></span></th></tr></thead>
                <tbody id="caatc-stock-rules"><?php foreach ($options['stock_thresholds'] as $rule) caatc_render_stock_rule_row($rule['max'], $rule['text']); ?></tbody>
            </table>
            <template id="caatc-stock-row"><table><tbody><?php caatc_render_stock_rule_row(); ?></tbody></table></template>
            <button type="button" class="button" id="caatc-add-stock-rule"><?php esc_html_e('Add stock rule', 'cart-tools-for-woocommerce'); ?></button>
            <input type="hidden" name="caatc_stock_rows" value="">
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="caatc-stock-backorder"><?php esc_html_e('Backorder message', 'cart-tools-for-woocommerce'); ?></label></th>
        <td><input class="regular-text" type="text" id="caatc-stock-backorder" name="caatc_options[stock_backorder_text]" value="<?php echo esc_attr($options['stock_backorder_text']); ?>">
            <p class="description"><?php esc_html_e('Optional. This message appears when the selected item is only available on backorder. Leave it empty for the usual stock message.', 'cart-tools-for-woocommerce'); ?></p>
        </td>
    </tr>
    <?php
}
