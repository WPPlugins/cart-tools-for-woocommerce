<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/payment-icons.php';

// Preview configured logos once for all designs. Checkout availability requires a customer session.
$caatc_registered_gateways = WC()->payment_gateways()->payment_gateways();
$caatc_preview_gateways = array_filter( $caatc_registered_gateways, static function ( $gateway ) {
    return $gateway->enabled === 'yes';
} );
$caatc_preview_html = caatc_render_payment_icon_list( array_slice( $caatc_preview_gateways, 0, 3 ), '', false );
?>
<form id="settings-form" class="caatc-payment-settings">
    <input type="hidden" name="tab" value="product-payment-settings">
    <h3><?php esc_html_e( 'Payment methods on the product page', 'cart-tools-for-woocommerce' ); ?></h3>
    <label>
        <input type="checkbox" name="caatc_options[show_product_payment_icons]" value="1" <?php checked( $options['show_product_payment_icons'] ); ?>>
        <?php esc_html_e( 'Show payment methods below the add-to-cart form', 'cart-tools-for-woocommerce' ); ?>
    </label>
    <p class="description"><?php esc_html_e( 'Shoppers can see this preview before their first purchase. At checkout, WooCommerce also considers the cart contents and customer details.', 'cart-tools-for-woocommerce' ); ?></p>
    <fieldset class="caatc-payment-designs">
        <legend><?php esc_html_e( 'Product page design', 'cart-tools-for-woocommerce' ); ?></legend>
        <p class="description"><?php echo esc_html( empty( $caatc_preview_gateways )
            ? __( 'Enable a payment method in WooCommerce to preview your store’s logos.', 'cart-tools-for-woocommerce' )
            : __( 'These previews show up to three of your enabled payment methods.', 'cart-tools-for-woocommerce' ) ); ?></p>
        <div class="caatc-payment-design-grid">
            <?php foreach ( caatc_product_payment_designs() as $caatc_design_key => $caatc_design_title ) : ?>
                <div class="caatc-payment-design-choice">
                    <input type="radio" id="caatc-pay-design-<?php echo esc_attr( $caatc_design_key ); ?>"
                        name="caatc_options[product_payment_design]" value="<?php echo esc_attr( $caatc_design_key ); ?>"
                        <?php checked( $options['product_payment_design'], $caatc_design_key ); ?> required>
                    <label for="caatc-pay-design-<?php echo esc_attr( $caatc_design_key ); ?>"><?php echo esc_html( $caatc_design_title ); ?></label>
                    <div class="caatc-product-payments" data-design="<?php echo esc_attr( $caatc_design_key ); ?>" aria-hidden="true">
                        <?php echo $caatc_preview_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caatc_render_payment_icon_list escapes all text and rebuilds gateway images from allowed sources. A generic post allowlist strips SVG and data-image logos. ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <p><button type="submit" class="button button-primary" id="save-settings"><?php esc_html_e( 'Save settings', 'cart-tools-for-woocommerce' ); ?></button></p>
</form>
