<?php
defined( 'ABSPATH' ) || exit;

/** Preview one published catalog product using WooCommerce's price formatting and media. */
function caatc_designer_preview_product() {
    $query = array( 'limit' => 1, 'status' => 'publish', 'visibility' => 'catalog', 'has_password' => false, 'orderby' => 'date', 'order' => 'DESC' );
    // Prefer an ordinary single-price product and include registered extension types as a fallback.
    foreach ( array( array( 'type' => 'simple' ), array() ) as $type_query ) {
        $products = wc_get_products( array_merge( $query, $type_query ) );
        if ( ! empty( $products[0] ) && ! post_password_required( $products[0]->get_id() ) ) {
            return $products[0];
        }
    }
    return false;
}

function caatc_designer_render_item( $product ) {
    if ( ! $product ) {
        echo '<p class="caatc-d-empty">' . esc_html__( 'No catalog product is available for this preview.', 'cart-tools-for-woocommerce' ) . '</p>';
        return;
    }
    ?>
    <div class="caatc-d-item">
        <?php if ( $product->get_image_id() ) { echo wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail', false, array( 'alt' => '', 'loading' => 'lazy' ) ); } ?>
        <div><strong><?php echo esc_html( $product->get_name() ); ?></strong>
            <span class="caatc-d-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span></div>
    </div>
    <?php
}

function caatc_designer_token_field( $component, $field, $value ) {
    $labels = array(
        'background' => __( 'Background color', 'cart-tools-for-woocommerce' ),
        'text'       => __( 'Text color', 'cart-tools-for-woocommerce' ),
        'accent'     => __( 'Accent color', 'cart-tools-for-woocommerce' ),
        'hover'      => __( 'Hover color', 'cart-tools-for-woocommerce' ),
        'radius'     => __( 'Corner radius', 'cart-tools-for-woocommerce' ),
        'width'      => __( 'Width', 'cart-tools-for-woocommerce' ),
        'size'       => __( 'Button size', 'cart-tools-for-woocommerce' ),
    );
    if ( ! isset( $labels[ $field ] ) ) { return; }
    $id = 'caatc-d-' . $component . '-' . $field;
    $name = 'caatc_options[designer_' . $component . '_' . $field . ']';
    ?>
    <div class="caatc-d-control">
        <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $labels[ $field ] ); ?></label>
        <div class="caatc-d-value">
        <?php if ( 'size' === $field ) : ?>
            <select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" data-d-token="size">
            <?php foreach ( array( 'small' => __( 'Small', 'cart-tools-for-woocommerce' ), 'medium' => __( 'Medium', 'cart-tools-for-woocommerce' ), 'large' => __( 'Large', 'cart-tools-for-woocommerce' ) ) as $size => $label ) : ?>
                <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $size, $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
            </select>
        <?php elseif ( in_array( $field, array( 'radius', 'width' ), true ) ) : ?>
            <?php
            $min = 'radius' === $field ? 0 : ( 'popup' === $component ? 320 : 280 );
            $max = 'radius' === $field ? 36 : ( 'popup' === $component ? 800 : 620 );
            ?>
            <input id="<?php echo esc_attr( $id ); ?>" type="number" required step="1" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $value ); ?>" name="<?php echo esc_attr( $name ); ?>" data-d-token="<?php echo esc_attr( $field ); ?>" aria-describedby="<?php echo esc_attr( $id . '-unit' ); ?>">
            <span id="<?php echo esc_attr( $id . '-unit' ); ?>">px</span>
        <?php else : ?>
            <input id="<?php echo esc_attr( $id ); ?>" type="color" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" data-d-token="<?php echo esc_attr( $field ); ?>">
            <input class="caatc-d-hex" type="text" required pattern="#[A-Fa-f0-9]{6}" maxlength="7" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( $value ); ?>" data-d-hex="<?php echo esc_attr( $field ); ?>" aria-label="<?php /* translators: %s is the color setting. */ echo esc_attr( sprintf( __( '%s in hexadecimal', 'cart-tools-for-woocommerce' ), $labels[ $field ] ) ); ?>">
        <?php endif; ?>
        </div>
    </div>
    <?php
}

function caatc_designer_render_preview( $component, $options, $product ) {
    $button_text = $options['button_add_to_cart_text'];
    $native_text = $product && $product->is_type( array( 'simple', 'variable' ) ) ? $product->single_add_to_cart_text() : __( 'Add to cart', 'cart-tools-for-woocommerce' );
    // The plugin's text filter may already return a saved custom label. Clearing the field restores WooCommerce's default.
    if ( '' !== $button_text && $native_text === $button_text ) { $native_text = __( 'Add to cart', 'cart-tools-for-woocommerce' ); }
    ?>
    <div class="caatc-d-viewport" data-d-device="desktop" data-d-viewport>
        <div class="caatc-d-screen" data-d-screen>
            <div class="caatc-d-store-name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
            <?php if ( 'button' === $component ) : ?>
                <div class="caatc-d-product">
                    <?php caatc_designer_render_item( $product ); ?>
                    <span class="caatc-d-buy" data-d-copy-preview="button_add_to_cart_text" data-d-fallback="<?php echo esc_attr( $native_text ); ?>"><?php echo esc_html( '' !== $button_text ? $button_text : $native_text ); ?></span>
                </div>
            <?php elseif ( 'popup' === $component ) : ?>
                <div class="caatc-d-overlay"><div class="caatc-d-popup">
                    <span aria-hidden="true" class="caatc-d-close">×</span>
                    <h4 data-d-copy-preview="popup_heading"><?php echo esc_html( $options['popup_heading'] ); ?></h4>
                    <p data-d-copy-preview="popup_message"><?php echo esc_html( $options['popup_message'] ); ?></p>
                    <?php caatc_designer_render_item( $product ); ?>
                    <div class="caatc-d-actions">
                        <span class="caatc-d-primary"><?php echo esc_html( $options['button_checkout'] ); ?></span>
                        <span class="caatc-d-secondary"><?php echo esc_html( $options['button_continue_shopping'] ); ?></span>
                        <span class="caatc-d-secondary"><?php echo esc_html( $options['button_view_cart'] ); ?></span>
                    </div>
                </div></div>
            <?php else : ?>
                <div class="caatc-d-overlay"><div class="caatc-d-drawer">
                    <header><h4><?php esc_html_e( 'Your cart', 'cart-tools-for-woocommerce' ); ?></h4><span aria-hidden="true">×</span></header>
                    <?php caatc_designer_render_item( $product ); ?>
                    <footer>
                        <span class="caatc-d-primary"><?php esc_html_e( 'Proceed to checkout', 'cart-tools-for-woocommerce' ); ?></span>
                        <span class="caatc-d-view"><?php esc_html_e( 'View cart', 'cart-tools-for-woocommerce' ); ?></span>
                    </footer>
                </div></div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function caatc_render_designer( $options ) {
    $components = array(
        'popup' => __( 'Popup', 'cart-tools-for-woocommerce' ),
        'button' => __( 'Add to cart button', 'cart-tools-for-woocommerce' ),
        'drawer' => __( 'Side cart', 'cart-tools-for-woocommerce' ),
    );
    $copy_fields = array(
        'popup_heading' => __( 'Popup heading', 'cart-tools-for-woocommerce' ),
        'popup_message' => __( 'Confirmation message', 'cart-tools-for-woocommerce' ),
        'button_add_to_cart_text' => __( 'Button label', 'cart-tools-for-woocommerce' ),
    );
    $product = caatc_designer_preview_product();
    $store_url = $product ? $product->get_permalink() : wc_get_page_permalink( 'shop' );
    ?>
    <form id="settings-form" class="caatc-designer" data-d-root>
        <input type="hidden" name="tab" value="designer">
        <input type="hidden" name="caatc_designer_revision" value="<?php echo esc_attr( caatc_designer_revision( $options ) ); ?>">
        <div class="caatc-d-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Cart components', 'cart-tools-for-woocommerce' ); ?>">
        <?php foreach ( $components as $key => $label ) : ?>
            <button type="button" id="caatc-d-tab-<?php echo esc_attr( $key ); ?>" role="tab" data-d-tab="<?php echo esc_attr( $key ); ?>" aria-controls="caatc-d-panel-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo 'popup' === $key ? 'true' : 'false'; ?>" tabindex="<?php echo 'popup' === $key ? '0' : '-1'; ?>"><?php echo esc_html( $label ); ?></button>
        <?php endforeach; ?>
        </div>
        <?php foreach ( $components as $key => $label ) :
            $values = caatc_designer_values( $key, $options );
            $enabled = ! empty( $options[ 'designer_' . $key ] );
            ?>
            <section class="caatc-d-panel" id="caatc-d-panel-<?php echo esc_attr( $key ); ?>" role="tabpanel" aria-labelledby="caatc-d-tab-<?php echo esc_attr( $key ); ?>" data-d-component="<?php echo esc_attr( $key ); ?>" data-d-neutral="<?php echo esc_attr( wp_json_encode( caatc_designer_neutral_values( $key ) ) ); ?>" <?php echo 'popup' === $key ? '' : 'hidden'; ?>>
                <div class="caatc-d-tools">
                    <h3><?php echo esc_html( $label ); ?></h3>
                    <label class="caatc-d-enable"><input type="checkbox" data-d-enable name="caatc_options[designer_<?php echo esc_attr( $key ); ?>_enabled]" value="1" <?php checked( $enabled ); ?>><?php esc_html_e( 'Use custom design', 'cart-tools-for-woocommerce' ); ?></label>
                    <?php foreach ( $values as $field => $value ) { caatc_designer_token_field( $key, $field, $value ); } ?>
                    <button type="button" class="button caatc-d-neutral" data-d-reset><?php esc_html_e( 'Apply neutral design', 'cart-tools-for-woocommerce' ); ?></button>
                    <?php $names = 'popup' === $key ? array( 'popup_heading', 'popup_message' ) : ( 'button' === $key ? array( 'button_add_to_cart_text' ) : array() ); ?>
                    <?php foreach ( $names as $name ) : ?>
                        <label class="caatc-d-copy" for="caatc-d-copy-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $copy_fields[ $name ] ); ?></label>
                        <?php if ( 'popup_message' === $name ) : ?>
                            <textarea rows="3" id="caatc-d-copy-popup_message" name="caatc_options[popup_message]" data-d-copy="popup_message"><?php echo esc_textarea( $options['popup_message'] ); ?></textarea>
                        <?php else : ?>
                        <input type="text" id="caatc-d-copy-<?php echo esc_attr( $name ); ?>" name="caatc_options[<?php echo esc_attr( $name ); ?>]" data-d-copy="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $options[ $name ] ); ?>" <?php if ( 'button_add_to_cart_text' === $name ) : ?>placeholder="<?php esc_attr_e( 'Use the WooCommerce label', 'cart-tools-for-woocommerce' ); ?>"<?php endif; ?>>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ( ( 'popup' === $key && empty( $options['enable_popup'] ) ) || ( 'drawer' === $key && 'side_cart' !== $options['cart_display_mode'] ) ) : ?>
                        <p class="caatc-d-feature">
                            <?php echo esc_html( 'popup' === $key ? __( 'The confirmation popup is currently off.', 'cart-tools-for-woocommerce' ) : __( 'Your theme currently controls the header cart.', 'cart-tools-for-woocommerce' ) ); ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=caatc-settings' ) . ( 'popup' === $key ? '#enable_popup' : '#caatc-cart-display' ) ); ?>"><?php esc_html_e( 'Open cart settings', 'cart-tools-for-woocommerce' ); ?></a>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="caatc-d-preview">
                    <div class="caatc-d-preview-head"><h3><?php esc_html_e( 'Live preview', 'cart-tools-for-woocommerce' ); ?></h3>
                        <div role="group" aria-label="<?php esc_attr_e( 'Preview width', 'cart-tools-for-woocommerce' ); ?>" class="caatc-d-devices">
                            <button type="button" data-d-device-choice="desktop" aria-pressed="true"><?php esc_html_e( 'Desktop', 'cart-tools-for-woocommerce' ); ?></button>
                            <button type="button" data-d-device-choice="mobile" aria-pressed="false"><?php esc_html_e( 'Mobile', 'cart-tools-for-woocommerce' ); ?></button>
                        </div>
                    </div>
                    <?php caatc_designer_render_preview( $key, $options, $product ); ?>
                    <div class="caatc-d-preview-info">
                        <?php if ( 'button' === $key ) : ?><label><input type="checkbox" data-d-hover><?php esc_html_e( 'Preview hover state', 'cart-tools-for-woocommerce' ); ?></label><?php endif; ?>
                        <p data-d-draft <?php echo $enabled ? 'hidden' : ''; ?>><?php esc_html_e( 'Design draft. Your existing styling is active until you enable and save this design.', 'cart-tools-for-woocommerce' ); ?></p>
                        <p data-d-active <?php echo $enabled ? '' : 'hidden'; ?>><?php esc_html_e( 'Save your changes to apply this design to the storefront.', 'cart-tools-for-woocommerce' ); ?></p>
                        <?php if ( $store_url ) : ?><a href="<?php echo esc_url( $store_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open storefront in a new tab', 'cart-tools-for-woocommerce' ); ?></a><?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
        <p class="caatc-d-save"><button type="submit" class="button button-primary" id="save-settings"><?php esc_html_e( 'Save settings', 'cart-tools-for-woocommerce' ); ?></button></p>
    </form>
    <?php
}
