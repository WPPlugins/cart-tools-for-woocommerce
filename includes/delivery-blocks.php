<?php
defined( 'ABSPATH' ) || exit;

/** Move the compatibility hook's row to the native button in this rendered form. */
function caatc_place_block_delivery_row( $html, $button_slot ) {
    $start = '<!--caatc-delivery-row-start-->';
    $end   = '<!--caatc-delivery-row-end-->';
    $row_start = strpos( $html, $start );
    if ( false !== $row_start ) {
        $content_start = $row_start + strlen( $start );
        $row_end = strpos( $html, $end, $content_start );
        if ( false !== $row_end && false !== strpos( $html, $button_slot ) ) {
            $row = substr( $html, $content_start, $row_end - $content_start );
            $html = substr_replace( $html, '', $row_start, $row_end + strlen( $end ) - $row_start );
            $slot = strpos( $html, $button_slot );
            if ( false !== $slot ) {
                $html = substr_replace( $html, $row, $slot, strlen( $button_slot ) );
            }
        }
    }
    return str_replace( array( $start, $end, $button_slot ), '', $html );
}

/** Register for server-rendered variation data and subsequent Store API requests alike. */
function caatc_register_block_delivery_variations() {
    if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ||
        ! class_exists( 'Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\ProductSchema' ) ) {
        return;
    }
    if ( empty( caatc_get_options()['enable_delivery_display'] ) ) {
        return;
    }

    woocommerce_store_api_register_endpoint_data( array(
        'endpoint'      => \Automattic\WooCommerce\StoreApi\Schemas\V1\ProductSchema::IDENTIFIER,
        'namespace'     => 'caatc_delivery',
        'schema_type'   => ARRAY_A,
        'data_callback' => static function ( $item ) {
            if ( ! $item instanceof WC_Product_Variation || ! $item->variation_is_active() || ! $item->variation_is_visible() ) {
                return array();
            }
            $options = caatc_get_options();
            return caatc_delivery_has_source( $options ) ? array( 'text' => caatc_delivery_text( $item, $options ) ) : array();
        },
        'schema_callback' => static function () {
            return array( 'text' => array( 'type' => 'string', 'readonly' => true ) );
        },
    ) );
}

/** Enable block-specific placement only on an eligible single product. */
function caatc_setup_delivery_block( $options, $product_id, $variable, $text ) {
    if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'woocommerce/add-to-cart-with-options' ) ) {
        return;
    }

    $below = 'before' !== $options['delivery_position'];
    $button_slot = '<!--caatc-delivery-button-' . $product_id . '-->';
    if ( $below ) {
        add_filter(
            'render_block_woocommerce/product-button',
            static function ( $html, $block, $instance ) use ( $product_id, $button_slot ) {
                if ( '' !== $html && ! empty( $instance->context['woocommerce/isDescendantOfAddToCartWithOptions'] ) &&
                    (int) ( $instance->context['postId'] ?? 0 ) === $product_id ) {
                    return $html . $button_slot;
                }
                return $html;
            },
            10,
            3
        );
    }

    add_filter(
        'render_block_woocommerce/add-to-cart-with-options',
        static function ( $html, $block, $instance ) use ( $product_id, $variable, $below, $button_slot, $options, $text ) {
            if ( (int) ( $instance->context['postId'] ?? 0 ) !== $product_id ) {
                return $html;
            }

            // Some block themes deliberately disable WooCommerce's classic compatibility hooks.
            if ( false === strpos( $html, 'class="caatc-delivery"' ) ) {
                $form_start = stripos( $html, '<form ' );
                $form_end = false === $form_start ? false : stripos( $html, '</form>', $form_start );
                if ( false === $form_end ) {
                    return str_replace( $button_slot, '', $html );
                }
                ob_start();
                caatc_print_delivery_notice( $options, $product_id, $text );
                $notice = ob_get_clean();
                if ( $below ) {
                    $notice = '<div class="caatc-delivery-row">' . $notice . '</div>';
                    $slot = strpos( $html, $button_slot, $form_start );
                    $offset = false !== $slot && $slot < $form_end ? $slot : $form_end;
                } else {
                    $offset = strpos( $html, '>', $form_start ) + 1;
                }
                $html = substr_replace( $html, $notice, $offset, 0 );
            }
            if ( $below ) {
                $html = caatc_place_block_delivery_row( $html, $button_slot );
            }
            if ( ! $variable ) {
                return $html;
            }

            $tags = new WP_HTML_Tag_Processor( $html );
            if ( $tags->next_tag( array( 'tag_name' => 'FORM', 'class_name' => 'wc-block-add-to-cart-with-options' ) ) &&
                $tags->next_tag( array( 'class_name' => 'caatc-delivery' ) ) ) {
                $path = 'state.productVariationInContext.extensions.caatc_delivery.text';
                $tags->set_attribute( 'data-wp-bind--hidden', 'woocommerce/products::!' . $path );
                if ( $tags->next_tag( array( 'class_name' => 'caatc-delivery__time' ) ) ) {
                    $tags->set_attribute( 'data-wp-text', 'woocommerce/products::' . $path );
                }
            }
            return $tags->get_updated_html();
        },
        10,
        3
    );
}
