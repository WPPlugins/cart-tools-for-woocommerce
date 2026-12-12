<?php
defined( 'ABSPATH' ) || exit;

function caatc_register_delivery_hooks() {
    add_action( 'wp', 'caatc_setup_delivery_product' );

    // Register after translation loading and before blocks are rendered or REST dispatches.
    add_action( 'init', 'caatc_register_block_delivery_variations', 10 );

    // WooCommerce resolves large variation lists via its existing AJAX endpoint.
    add_action( 'wc_ajax_get_variation', 'caatc_setup_delivery_lookup', 1 );
    add_action( 'wp_ajax_woocommerce_get_variation', 'caatc_setup_delivery_lookup', 1 );
    add_action( 'wp_ajax_nopriv_woocommerce_get_variation', 'caatc_setup_delivery_lookup', 1 );
}

function caatc_delivery_has_source( $options ) {
    return ! empty( $options['enable_delivery_display'] ) && (
        '' !== $options['delivery_text'] || '' !== $options['delivery_backorder_text'] || has_filter( 'caatc_delivery_text' )
    );
}

/** Resolve the notice for one sellable, physical item in the current customer context. */
function caatc_delivery_text( $product, $options ) {
    if ( ! $product->is_in_stock() || ! $product->is_purchasable() ||
        ! $product->needs_shipping() || ! $product->has_enough_stock( 1 ) ) {
        return '';
    }

    $text = $product->is_on_backorder( 1 ) ? $options['delivery_backorder_text'] : $options['delivery_text'];
    /** Filter the shop's notice per product or variation, e.g. for a shipping integration. */
    $text = apply_filters( 'caatc_delivery_text', $text, $product, $options );
    return is_string( $text ) ? trim( wp_strip_all_tags( $text ) ) : '';
}

function caatc_setup_delivery_lookup() {
    $options = caatc_get_options();
    if ( caatc_delivery_has_source( $options ) ) {
        caatc_add_delivery_variation_filter( $options );
    }
}

/** Include just the resolved text in WooCommerce's inline or AJAX variation payload. */
function caatc_add_delivery_variation_filter( $options, $product_id = 0 ) {
    add_filter(
        'woocommerce_available_variation',
        static function ( $data, $parent, $variation ) use ( $options, $product_id ) {
            if ( ( $product_id && $product_id !== $parent->get_id() ) || ! is_array( $data ) ||
                empty( $data['variation_is_active'] ) || empty( $data['variation_is_visible'] ) ||
                empty( $data['is_purchasable'] ) || empty( $data['is_in_stock'] ) ) {
                return $data;
            }

            $text = caatc_delivery_text( $variation, $options );
            if ( '' !== $text ) {
                $data['caatc_delivery_text'] = $text;
            }
            return $data;
        },
        5010,
        3
    );
}

function caatc_setup_delivery_product() {
    if ( ! is_product() ) {
        return;
    }
    $options = caatc_get_options();
    if ( ! caatc_delivery_has_source( $options ) ) {
        return;
    }
    $product = wc_get_product( get_queried_object_id() );
    if ( ! $product || ! $product->is_type( array( 'simple', 'variable' ) ) ||
        ! $product->is_in_stock() || ! $product->is_purchasable() ) {
        return;
    }

    $product_id = $product->get_id();
    $variable = $product->is_type( 'variable' );
    $text = $variable ? '' : caatc_delivery_text( $product, $options );
    if ( $variable ) {
        caatc_add_delivery_variation_filter( $options, $product_id );
    } elseif ( '' === $text ) {
        return;
    }
    caatc_setup_delivery_block( $options, $product_id, $variable, $text );

    add_action(
        'wp_enqueue_scripts',
        static function () use ( $variable, $options ) {
            wp_enqueue_style( 'caatc-delivery', plugins_url( 'css/delivery.css', CAATC_PLUGIN_FILE ), array(), CAATC_DELIVERY_ASSET_VERSION );
            if ( $options['enable_delivery_film'] ) {
                wp_enqueue_script( 'caatc-delivery-film', plugins_url( 'js/delivery-film.js', CAATC_PLUGIN_FILE ), array(), CAATC_DELIVERY_ASSET_VERSION, true );
            }
            if ( 'controls' === $options['delivery_width'] ) {
                wp_enqueue_script( 'caatc-delivery-layout', plugins_url( 'js/delivery-layout.js', CAATC_PLUGIN_FILE ), array(), CAATC_STATIC_ASSET_VERSION, true );
            }
            if ( $variable ) {
                wp_enqueue_script( 'caatc-delivery', plugins_url( 'js/delivery.js', CAATC_PLUGIN_FILE ), array( 'jquery', 'wc-add-to-cart-variation' ), CAATC_STATIC_ASSET_VERSION, true );
            }
        },
        20
    );

    if ( $options['enable_delivery_film'] ) {
        add_action( 'wp_footer', 'caatc_render_delivery_film_dialog' );
    }

    $before_form = 'before' === $options['delivery_position'];
    add_action(
        $before_form ? 'woocommerce_before_add_to_cart_form' : 'woocommerce_after_add_to_cart_button',
        static function () use ( $product_id, $options, $text, $before_form ) {
            global $product;
            if ( ! $product instanceof WC_Product || $product_id !== $product->get_id() ) {
                return;
            }
            // Woo renders compatibility hooks separately from its button block.
            $native_row = ! $before_form && class_exists( 'WP_Block_Supports', false ) &&
                'woocommerce/add-to-cart-with-options' === ( WP_Block_Supports::$block_to_render['blockName'] ?? '' );
            if ( ! $before_form ) {
                if ( $native_row ) {
                    echo '<!--caatc-delivery-row-start-->';
                }
                echo '<div class="caatc-delivery-row">';
            }
            caatc_print_delivery_notice( $options, $product_id, $text );
            if ( ! $before_form ) {
                echo '</div>';
                if ( $native_row ) {
                    echo '<!--caatc-delivery-row-end-->';
                }
            }
        },
        $before_form ? PHP_INT_MAX : PHP_INT_MIN
    );
}

function caatc_print_delivery_notice( $options, $product_id, $text ) {
    ?>
    <div class="caatc-delivery" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-position="<?php echo 'before' === $options['delivery_position'] ? 'before' : 'after'; ?>" data-caatc-width="<?php echo esc_attr( $options['delivery_width'] ); ?>"<?php echo '' === $text ? ' hidden' : ''; ?>>
        <div class="caatc-delivery__copy" role="status" aria-atomic="true">
            <?php if ( '' !== $options['delivery_heading'] ) : ?>
                <span class="caatc-delivery__label"><?php echo esc_html( $options['delivery_heading'] ); ?></span>
            <?php endif; ?>
            <span class="caatc-delivery__time"><?php echo esc_html( $text ); ?></span>
        </div>
        <?php if ( $options['enable_delivery_film'] ) : ?>
            <a class="caatc-delivery__film" href="<?php echo esc_url( plugins_url( 'assets/delivery-journey-1.27.mp4', CAATC_PLUGIN_FILE ) ); ?>" aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'A parcel’s journey – watch the full-size video', 'cart-tools-for-woocommerce' ); ?>" data-no-instant>
                <picture>
                    <source media="(prefers-reduced-motion: reduce)" srcset="<?php echo esc_url( plugins_url( 'assets/delivery-journey-1.27-poster.webp', CAATC_PLUGIN_FILE ) ); ?>">
                    <img src="<?php echo esc_url( plugins_url( 'assets/delivery-journey-1.27.svg', CAATC_PLUGIN_FILE ) ); ?>" alt="" width="204" height="72" loading="lazy" decoding="async">
                </picture>
            </a>
        <?php endif; ?>
    </div>
    <?php
}

/** One native dialog for all delivery previews on this product page. */
function caatc_render_delivery_film_dialog() {
    ?>
    <dialog id="caatc-delivery-film-dialog" aria-labelledby="caatc-delivery-film-title">
        <div class="caatc-film-bar">
            <h2 id="caatc-delivery-film-title"><?php esc_html_e( 'A parcel’s journey', 'cart-tools-for-woocommerce' ); ?></h2>
            <button type="button" class="caatc-film-close" autofocus aria-label="<?php esc_attr_e( 'Close video', 'cart-tools-for-woocommerce' ); ?>"><span aria-hidden="true">×</span></button>
        </div>
        <video controls playsinline preload="none" width="816" height="288" aria-labelledby="caatc-delivery-film-title"></video>
    </dialog>
    <?php
}
