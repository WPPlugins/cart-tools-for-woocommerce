<?php
defined( 'ABSPATH' ) || exit;

define('CAATC_VERSION', '2.1.5');
define('CAATC_STOREFRONT_VERSION', CAATC_VERSION);
define('CAATC_STATIC_ASSET_VERSION', CAATC_VERSION);
define('CAATC_PRODUCT_CONTROLS_STYLE_VERSION', CAATC_VERSION);
define('CAATC_DELIVERY_ASSET_VERSION', CAATC_VERSION);
define('CAATC_FRONTEND_SCRIPT_VERSION', CAATC_VERSION);
define('CAATC_SIDE_CART_ASSET_VERSION', CAATC_VERSION);
define('CAATC_SIDE_CART_SCRIPT_VERSION', CAATC_VERSION);
require_once __DIR__ . '/request.php';
require_once __DIR__ . '/designer-settings.php';
require_once __DIR__ . '/designer-storefront.php';
require_once __DIR__ . '/variations.php';
require_once __DIR__ . '/popup-cart.php';
require_once __DIR__ . '/cart-fragments.php';
require_once __DIR__ . '/loop-links.php';
require_once __DIR__ . '/side-cart.php';
require_once __DIR__ . '/delivery.php';
require_once __DIR__ . '/delivery-blocks.php';

// HPOS compatibility applies to order storage; we do not write directly to order tables.
add_action('before_woocommerce_init', static function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', CAATC_PLUGIN_FILE, true);
    }
});

add_filter( 'wp_consent_api_registered_' . plugin_basename( CAATC_PLUGIN_FILE ), '__return_true' );

/** The Consent API can allow an unset choice on opt-out sites. Count only an explicit grant. */
function caatc_visitor_has_consent( $category, $service = '' ) {
    if ( ! function_exists( 'wp_has_consent' ) ) return false;
    $name = apply_filters( 'wp_consent_cookie_prefix', 'wp_consent' ) . '_' . $category; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Consent API's public cookie-prefix filter.
    if ( ! isset( $_COOKIE[ $name ] ) || 'allow' !== $_COOKIE[ $name ] || true !== wp_has_consent( $category ) ) return false;
    return '' === $service || ! function_exists( 'wp_is_service_denied' ) || ! wp_is_service_denied( $service );
}

function caatc_register_consent_script() {
    wp_register_script( 'caatc-consent', plugins_url( 'js/consent.js', CAATC_PLUGIN_FILE ), array(), CAATC_STATIC_ASSET_VERSION, true );
}

/** Use external payment resources already selected for this page by the gateway. */
function caatc_payment_resource_hints($urls, $type) {
    $scripts = wp_scripts();
    $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
    foreach ($scripts->queue as $handle) {
        $src = $scripts->registered[$handle]->src ?? '';
        if (!is_string($src) || !preg_match('~(?:payment|gateway|stripe|paypal|wcpay|klarna|mollie|adyen|square|braintree)~i', $handle . ' ' . $src)) continue;
        $parts = wp_parse_url($src);
        if (empty($parts['host']) || $parts['host'] === $home_host || ($parts['scheme'] ?? 'https') !== 'https') continue;
        $origin = 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $urls[] = $type === 'preconnect' ? array('href' => $origin, 'crossorigin' => 'anonymous') : $origin;
    }
    return $urls;
}

/** Identify embedded and dynamically rendered forms without relying on theme classes. */
function caatc_render_product_form_marker() {
    global $product;
    if ( ! $product instanceof WC_Product ) return;
    $type = $product->get_type();
    if ( ! in_array( $type, array( 'simple', 'variable' ), true )
        || $type !== apply_filters( 'woocommerce_add_to_cart_handler', $type, $product )
        || ( 'simple' === $type && ( $product->has_options() || has_action( 'woocommerce_add_to_cart_handler_simple' ) ) ) ) {
        $type = 'native';
    }
    echo '<span hidden aria-hidden="true" data-caatc-form-product="' . esc_attr( $product->get_id() ) .
        '" data-caatc-form-type="' . esc_attr( $type ) . '" data-caatc-form-url="' . esc_url( $product->get_permalink() ) . '"></span>';
}

function caatc_is_porto_theme() {
    return defined( 'PORTO_VERSION' ) || 'porto' === strtolower( wp_basename( get_template() ) );
}

function caatc_is_block_checkout() {
    if (!function_exists('wc_get_page_id')) return false;
    $id = wc_get_page_id('checkout');
    $post = $id > 0 ? get_post($id) : null;
    return $post && function_exists('has_block') && has_block('woocommerce/checkout', $post);
}

function caatc_is_block_cart() {
    if (!function_exists('wc_get_page_id')) return false;
    $id = wc_get_page_id('cart');
    $post = $id > 0 ? get_post($id) : null;
    return $post && function_exists('has_block') && has_block('woocommerce/cart', $post);
}

function caatc_enqueue_payment_icons_style() {
    wp_enqueue_style( 'caatc-payment-icons', plugins_url( 'css/payment-icons.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
}

function caatc_payment_icons_html() {
    require_once __DIR__ . '/payment-icons.php';
    return caatc_render_available_payment_icons();
}

/**
 * Definiert die Standardwerte des Plugins.
 */
function caatc_get_default_options() {
    return array(
        // --- Popup ---
        'popup_heading'                     => __( 'Added to cart', 'cart-tools-for-woocommerce' ),
        'popup_message'                     => __( 'The item is now in your cart.', 'cart-tools-for-woocommerce' ),
        'button_view_cart'                  => __( 'View cart', 'cart-tools-for-woocommerce' ),
        'button_checkout'                   => __( 'Proceed to checkout', 'cart-tools-for-woocommerce' ),
        'button_continue_shopping'          => __( 'Continue shopping', 'cart-tools-for-woocommerce' ),
        'button_add_to_cart_text'           => '',
        'single_button_design'                => 'neutral',

        'popup_width'                       => '500px',
        'popup_bg_color'                    => '#ffffff',
        'popup_text_color'                  => '#202124',
        'popup_button_color'                => '#30363c',

        'enable_popup'                      => true,
        'cart_skin'                         => 'neutral',
        'auto_select_variation'             => false,
        'designer_popup'                    => array(),
        'designer_button'                   => array(),
        'designer_drawer'                   => array(),
        'designer_popup_draft'              => array(),
        'designer_button_draft'             => array(),
        'designer_drawer_draft'             => array(),
        'cart_display_mode'                 => 'theme',
        'show_popup_payment_icons'          => false,
        'show_side_cart_payment_icons'      => false,
        'show_product_payment_icons'        => false,
        'product_payment_design'            => 'compact',
        'test_popup_layout'                 => false,
        'enable_popup_auto_close'           => false,
        'popup_auto_close_delay'            => 5,
        'enable_popup_close_on_outside_click' => false,

        // --- Performance ---
        'fragment_mode'                     => 'auto',
        'local_statistics_mode'                   => 'off',
        'enable_remove_hooks'               => false,
        'enable_cache_products'             => false,
        'enable_minimize_cart_data'         => false,
        'enable_dequeue_non_shop'           => false,
        'enable_reduce_heartbeat'           => false,
        'enable_lazy_load_cart_images'      => false,
        'enable_session_optimization'       => false,
        'enable_hide_minicart_on_cart'      => false,
        'enable_memory_store_sessions'      => false,
        'enable_dns_prefetch'               => false,
        'enable_checkout_preload'           => false,
        'enable_critical_css'               => false,
        'enable_async_defer_scripts'        => false,
        'enable_memory_store_integration'   => false,
        'enable_lazy_load_recommendations'  => true,
        'enable_conditional_script_loading' => false,

        // --- Checkout ---
        'enable_remove_checkout_scripts'    => false,
        'enable_optimize_checkout_fields'   => false,
        'enable_checkout_dns_prefetch'      => false,
        'enable_checkout_async_payments'    => false,
        'remove_cross_sells_at_checkout'    => false,
        'remove_shipping_calculator'        => false,
        'remove_coupon_field'               => false,
        'reduce_ajax_recalc'                => false,

        // --- Empfehlungen ---
        'enable_recommendations'            => false,
        'ga4_opt_in' => false,
        'meta_opt_in' => false,
        'recommendation_type'               => 'related',
        'recommendation_count'              => 3,
        'recommendation_title'              => __( 'You may also like', 'cart-tools-for-woocommerce' ),
        'recommendation_image_size'         => 'thumbnail',
        'recommendation_exclude_ids'        => '',
        'recommendation_title_color'        => '#252525',
        'recommendation_text_color'         => '#252525',
        'recommendation_bg_color'           => 'transparent',

        // --- Lageranzeige ---
        'enable_stock_display'              => false,     // Lageranzeige an/aus
        'stock_thresholds'                  => array(),
        'stock_backorder_text'              => '',
        'out_of_stock_behavior'             => 'disable', // 'hide' oder 'disable'
        'out_of_stock_text'                 => __( 'Unavailable', 'cart-tools-for-woocommerce' ),
        'in_stock_text'                     => __( 'Add to cart', 'cart-tools-for-woocommerce' ),

        // Lieferzeiten auf der Produktseite
        'enable_delivery_display'           => false,
        'enable_delivery_film'              => false,
        'delivery_heading'                  => __( 'Delivery time', 'cart-tools-for-woocommerce' ),
        'delivery_text'                     => '',
        'delivery_backorder_text'           => '',
        'delivery_position'                 => 'after',
        'delivery_width'                    => 'controls',
    );
}

function caatc_single_button_designs() {
    return array(
        'neutral'    => __( 'Neutral', 'cart-tools-for-woocommerce' ),
        'original'   => __( 'Theme design', 'cart-tools-for-woocommerce' ),
        'leuchtturm' => __( 'Gold', 'cart-tools-for-woocommerce' ),
        'welle'      => __( 'Navy', 'cart-tools-for-woocommerce' ),
        'plakette'   => __( 'Sand badge', 'cart-tools-for-woocommerce' ),
        'kompakt'    => __( 'Compact', 'cart-tools-for-woocommerce' ),
        'maritime'   => __( 'Maritime', 'cart-tools-for-woocommerce' ),
        'shimmer'    => __( 'Maritime with shimmer', 'cart-tools-for-woocommerce' ),
    );
}

function caatc_product_payment_designs() {
    return array(
        'compact' => __( 'Compact logo strip', 'cart-tools-for-woocommerce' ),
        'sand'    => __( 'Sand card', 'cart-tools-for-woocommerce' ),
        'navy'    => __( 'Navy', 'cart-tools-for-woocommerce' ),
        'minimal' => __( 'Simple row', 'cart-tools-for-woocommerce' ),
        'icons'   => __( 'Small icons only', 'cart-tools-for-woocommerce' ),
    );
}

function caatc_performance_choices() {
    return array(
        'fragment_mode' => array(
            'auto'    => __( 'Detect automatically', 'cart-tools-for-woocommerce' ),
            'classic' => __( 'Update the classic mini-cart', 'cart-tools-for-woocommerce' ),
            'block'   => __( 'Prefer the WooCommerce Mini-Cart block', 'cart-tools-for-woocommerce' ),
        ),
        'local_statistics_mode' => array(
            'off'      => __( 'Off', 'cart-tools-for-woocommerce' ),
            'basic'    => __( 'Cart additions only', 'cart-tools-for-woocommerce' ),
            'detailed' => __( 'Cart additions, popup clicks and completed orders', 'cart-tools-for-woocommerce' ),
        ),
    );
}

/**
 * Holt die gespeicherten Plugin-Optionen
 * und füllt fehlende Keys mit den Standardwerten auf.
 */
function caatc_get_options() {
    static $last_saved = null;
    static $options = null;
    static $last_locale = null;
    $locale = determine_locale();
    $saved = get_option( 'caatc_options', array() );
    if (!is_array($saved)) $saved = array();
    if (is_array($options) && $saved === $last_saved && $locale === $last_locale) return $options;
    $last_saved = $saved;
    $last_locale = $locale;
    $defaults = caatc_get_default_options();
    $options = wp_parse_args( $saved, $defaults );
    foreach ( array( 'popup', 'button', 'drawer' ) as $component ) {
        foreach ( array( 'designer_' . $component, 'designer_' . $component . '_draft' ) as $key ) {
            if ( ! is_array( $options[ $key ] ) || $options[ $key ] ) {
                $options[ $key ] = caatc_designer_clean_values( $component, $options[ $key ] ) ?: array();
            }
        }
    }
    // In 1.20.0 the mode selected the add confirmation. The header now has its own choice.
    // Keep the merchant's enable_popup flag, including an explicitly disabled confirmation.
    if ($options['cart_display_mode'] !== 'theme') $options['cart_display_mode'] = 'side_cart';
    if (!in_array($options['cart_skin'], array('neutral', 'maritime'), true)) $options['cart_skin'] = 'neutral';
    if (!is_string($options['stock_backorder_text'])) $options['stock_backorder_text'] = '';
    if (!is_array($options['stock_thresholds'])) $options['stock_thresholds'] = array();
    if (!in_array($options['delivery_width'], array('controls', 'column', 'compact'), true)) {
        $options['delivery_width'] = $defaults['delivery_width'];
    }
    $design   = $options['single_button_design'];
    if ( ! is_string( $options['product_payment_design'] ) || ! isset( caatc_product_payment_designs()[ $options['product_payment_design'] ] ) ) {
        $options['product_payment_design'] = $defaults['product_payment_design'];
    }
    if ( ! is_string( $design ) || ! isset( caatc_single_button_designs()[$design] ) ) {
        $options['single_button_design'] = $defaults['single_button_design'];
    }
    foreach (caatc_performance_choices() as $key => $choices) {
        if (!is_string($options[$key]) || !isset($choices[$options[$key]])) {
            $options[$key] = $defaults[$key];
        }
    }
    return $options;
}

/** Only replace values still equal to a former shipped default on first upgrade. */
function caatc_previous_popup_defaults() {
    return array(
        'popup_heading' => 'Eine Gute Wahl!',
        'popup_message' => 'Du hast das Produkt erfolgreich zum Warenkorb hinzugefügt!',
        'button_continue_shopping' => 'Weiter einkaufen',
        'recommendation_title' => 'Empfohlene Produkte',
        'popup_bg_color' => '#ffffff',
        'popup_text_color' => '#000000',
        'popup_button_color' => '#aa9f7c',
    );
}
/**
 * Copy settings once and remember whether the site upgraded from an older release.
 * A manual ZIP update can skip the activation hook.
 */
function caatc_migrate_option_name() {
    if ( false !== get_option( 'caatc_install_origin', false ) ) {
        return;
    }

    $previous = get_option( 'custom_ajax_add_to_cart_options', null );
    $upgrade = is_array( $previous ) || get_option( 'caatc_store_settings_version' )
        || get_option( 'caatc_popup_design_version' ) || get_option( 'caatc_statistics_schema' );
    if ( is_array( $previous ) && null === get_option( 'caatc_options', null ) ) {
        if ( ! add_option( 'caatc_options', $previous ) && null === get_option( 'caatc_options', null ) ) {
            return;
        }
    }
    add_option( 'caatc_install_origin', $upgrade ? 'upgrade' : 'new', '', true );
}
add_action( 'woocommerce_loaded', 'caatc_migrate_option_name', -1 );
register_activation_hook( CAATC_PLUGIN_FILE, 'caatc_migrate_option_name' );

function caatc_legacy_store_defaults() {
    return array(
        'popup_heading' => 'Frisch an Bord!',
        'popup_message' => 'Dein Fundstück liegt jetzt im Warenkorb.',
        'button_view_cart' => 'Warenkorb anzeigen',
        'button_checkout' => 'Zur Kasse',
        'button_continue_shopping' => 'Weiterstöbern',
        'button_add_to_cart_text' => '⚓ In den Warenkorb',
        'single_button_design' => 'maritime',
        'cart_skin' => 'maritime',
        'popup_bg_color' => '#fcf8ef',
        'popup_text_color' => '#172f3a',
        'popup_button_color' => '#e9bd70',
        'cart_display_mode' => 'side_cart',
        'recommendation_title' => 'Mehr aus dem Küstensortiment',
        'enable_delivery_display' => true,
        'enable_delivery_film' => true,
        'auto_select_variation' => true,
        'enable_conditional_script_loading' => true,
        'delivery_heading' => 'Lieferzeit',
        'in_stock_text' => 'In den Warenkorb',
        'out_of_stock_text' => 'Nicht verfügbar',
    );
}

/**
 * Freeze the formerly implicit 1.x defaults for existing shops. On a new site
 * the neutral defaults stay dynamic and can follow the storefront language.
 * Run before the table installers, including on multisite and manual updates.
 */
function caatc_upgrade_store_settings() {
    if ( get_option( 'caatc_store_settings_version' ) === '2' ) return;
    $saved = get_option( 'caatc_options', null );
    if ( is_array( $saved ) || get_option( 'caatc_popup_design_version' ) || get_option( 'caatc_statistics_schema' ) ) {
        $saved = is_array( $saved ) ? $saved : array();
        update_option( 'caatc_options', $saved + caatc_legacy_store_defaults() );
    }
    update_option( 'caatc_store_settings_version', '2', true );
}
add_action( 'woocommerce_loaded', 'caatc_upgrade_store_settings', 1 );
register_activation_hook( CAATC_PLUGIN_FILE, 'caatc_upgrade_store_settings' );

/** Verify a schema installation against the current site's database, before setting its version marker. */
function caatc_stats_table_exists($table) {
    global $wpdb;
    return $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Called only during installation or migration; the schema marker caches success.
}

/** Atomic statistics table. Existing counters migrate once without losing past data. */
function caatc_ensure_statistics_table() {
    $version = get_option('caatc_statistics_schema', '');
    if ('1.12.0' === $version) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'caatc_statistics';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
stat_type varchar(64) NOT NULL,
total bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (stat_type)
) {$charset};");
    $old = get_option('custom_ajax_add_to_cart_statistics', array());
    if (is_array($old)) {
        foreach ($old as $key => $value) {
            if (in_array($key, array('button_add_to_cart','button_view_cart','button_checkout','button_continue_shopping','recommendation_clicks'), true) && absint($value)) {
                // INSERT IGNORE preserves a counter already migrated or incremented by another request.
                $written = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (stat_type,total) VALUES (%s,%d)", $table, $key, absint($value))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Idempotent migration write to the plugin table.
                if (false === $written) return;
            }
        }
    }
    if (!$wpdb->last_error && caatc_stats_table_exists($table)) {
        update_option('caatc_statistics_schema', '1.12.0', false);
    }
}
register_activation_hook(CAATC_PLUGIN_FILE, 'caatc_ensure_statistics_table');
add_action('admin_init', 'caatc_ensure_statistics_table');
add_action('woocommerce_loaded', 'caatc_ensure_statistics_table', 1);
// Woo loads all three independent migration checks on every request.
add_action('woocommerce_loaded', static function () {
    if (function_exists('wp_prime_option_caches')) {
        wp_prime_option_caches(array('caatc_statistics_schema', 'caatc_popup_cart_schema', 'caatc_store_settings_version'));
    }
}, 0);

/**
 * Initialisiert das Plugin, wenn WooCommerce vorhanden ist.
 */
function caatc_init_plugin() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    // WooCommerce-Sessions dürfen nicht durch einen unvollständigen Cache-Handler
    // ersetzt werden. Der originale Session-Handler bleibt erhalten.

    class CAATC_Cart_Tools {
        private $admin_screens = array();
        private $pending_statistics = array();
        private $frontend_assets_ready = false;
        private $rendered_loop_purchase = false;

        public function __construct() {
            caatc_register_delivery_hooks();
            add_action( 'woocommerce_before_add_to_cart_button', 'caatc_render_product_form_marker', 1 );

            // Admin-Bereich
            add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
            add_filter( 'plugin_action_links_' . plugin_basename( CAATC_PLUGIN_FILE ), static function ( $links ) {
                if ( current_user_can( 'manage_woocommerce' ) ) {
                    array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=caatc-settings' ) ) . '">' . esc_html__( 'Settings', 'cart-tools-for-woocommerce' ) . '</a>' );
                }
                return $links;
            } );
            add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );

            // AJAX: Tabs & Einstellungen
            add_action( 'wp_ajax_caatc_load_tab', array( $this, 'ajax_load_tab_content' ) );
            add_action( 'wp_ajax_caatc_save_settings', array( $this, 'ajax_save_settings' ) );

            // Frontend: Skripte
            add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_ajax_add_to_cart_scripts' ) );
            add_action( 'wp', array( $this, 'watch_loop_purchases' ) );
            add_action( 'wp', static function () {
                if ( ! is_product() || wp_doing_ajax() || empty( caatc_get_options()['show_product_payment_icons'] ) ) return;
                require_once __DIR__ . '/product-payments.php';
                caatc_setup_product_payments();
            } );

            // AJAX: Add-to-Cart Handler
            add_action('wc_ajax_caatc_add', array($this, 'ajax_add_to_cart_handler'));
            add_action('wc_ajax_add_to_cart', array($this, 'prepare_loop_popup'), 1);
            add_action('wc_ajax_caatc_nonce', array($this, 'cart_nonce'));
            add_action('wc_ajax_caatc_stats', array($this, 'caatc_record_stats'));
            add_action('wc_ajax_caatc_recommendations', array($this, 'ajax_popup_recommendations'));
            add_action( 'wc_ajax_caatc_product_payment_icons', static function () {
                require_once __DIR__ . '/product-payment-data.php';
                caatc_ajax_product_payment_icons();
            } );
            add_action( 'wp_ajax_caatc_add', array( $this, 'ajax_add_to_cart_handler' ) );
            add_action( 'wp_ajax_nopriv_caatc_add', array( $this, 'ajax_add_to_cart_handler' ) );

            // Eigenständige Button-Gestaltung: nicht an die Popup-Aktivierung gekoppelt.
            add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_single_button_design' ), 30 );

            // Buttontext Single Product
            add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'change_loop_add_to_cart_text' ), 10, 2 );
            add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'change_add_to_cart_button_text' ), 10, 2 );

            // Performance & Minimieren
            add_action( 'wp', array( $this, 'optimize_woocommerce_hooks' ), 50 );


            // Warenkorb-Optimierungen
            add_action( 'init', array( $this, 'conditional_cart_optimizations' ) );

            // Checkout-Optimierungen
            add_action( 'init', array( $this, 'conditional_checkout_optimizations' ) );

            // Memory-Store
            add_action( 'init', array( $this, 'init_memory_store_integration' ) );

            // Statistiken
            add_action( 'wp_ajax_caatc_record_stats', array( $this, 'caatc_record_stats' ) );
            add_action( 'wp_ajax_nopriv_caatc_record_stats', array( $this, 'caatc_record_stats' ) );
        }

        // -------------------------------------------------------------------
        // ADMIN - Menü & Scripts
        // -------------------------------------------------------------------
        private function settings_tabs() {
            return array(
                'popup-settings'            => __( 'Cart, buttons and stock', 'cart-tools-for-woocommerce' ),
                'designer'                 => __( 'Designer', 'cart-tools-for-woocommerce' ),
                'product-payment-settings'  => __( 'Product payment methods', 'cart-tools-for-woocommerce' ),
                'delivery-settings'         => __( 'Delivery times', 'cart-tools-for-woocommerce' ),
                'recommendation-settings'   => __( 'Recommendations', 'cart-tools-for-woocommerce' ),
                'checkout-optimizations'    => __( 'Checkout', 'cart-tools-for-woocommerce' ),
                'performance-settings'      => __( 'Performance settings', 'cart-tools-for-woocommerce' ),
                'statistics'                => __( 'Statistics', 'cart-tools-for-woocommerce' ),
            );
        }

        private function settings_slug( $tab ) {
            return 'popup-settings' === $tab ? 'caatc-settings' : 'caatc-' . $tab;
        }

        public function add_admin_menu() {
            $parent = $this->settings_slug( 'popup-settings' );
            $hook = add_menu_page(
                'Cart Tools for WooCommerce', __( 'Cart Tools', 'cart-tools-for-woocommerce' ),
                'manage_woocommerce', $parent, array( $this, 'admin_page' ), 'dashicons-cart', 56
            );
            $this->admin_screens[$hook] = 'popup-settings';
            foreach ( $this->settings_tabs() as $tab => $title ) {
                $hook = add_submenu_page( $parent, $title, $title, 'manage_woocommerce', $this->settings_slug( $tab ), array( $this, 'admin_page' ) );
                if ( $hook ) $this->admin_screens[$hook] = $tab;
            }
        }

        public function admin_scripts( $hook ) {
            if ( ! isset( $this->admin_screens[$hook] ) ) return;
            wp_enqueue_style( 'caatc-admin-settings', plugins_url( 'css/admin.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
            if ( 'designer' === $this->admin_screens[$hook] ) {
                wp_enqueue_style( 'caatc-designer', plugins_url( 'css/designer.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
                wp_enqueue_script( 'caatc-designer', plugins_url( 'js/designer.js', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION, true );
            }
            wp_enqueue_script( 'jquery' );
            wp_enqueue_style( 'caatc-product-controls', plugins_url( 'css/product-controls.css', CAATC_PLUGIN_FILE ), array(), CAATC_PRODUCT_CONTROLS_STYLE_VERSION );
            wp_enqueue_style( 'caatc-product-payments', plugins_url( 'css/product-payments.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
            wp_enqueue_style( 'caatc-payment-design-picker', plugins_url( 'css/payment-design-picker.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
            wp_enqueue_script( 'caatc-admin', plugin_dir_url( CAATC_PLUGIN_FILE ) . 'js/admin.js', array('jquery', 'wp-i18n'), CAATC_STATIC_ASSET_VERSION, true );
            wp_set_script_translations( 'caatc-admin', 'cart-tools-for-woocommerce' );
            wp_localize_script( 'caatc-admin', 'caatcAdminSettings', array(
                'ajax_url'   => admin_url( 'admin-ajax.php' ),
                'ajax_nonce' => wp_create_nonce( 'caatc_admin_settings' ),
            ) );
        }

        public function admin_page() {
            $tab = $this->admin_screens[get_current_screen()->id] ?? 'popup-settings';
            ?>
            <div class="wrap caatc-admin">
                <h1>Cart Tools for WooCommerce</h1>
                <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings', 'cart-tools-for-woocommerce' ); ?>">
                    <?php foreach ( $this->settings_tabs() as $key => $label ) : ?>
                        <a class="nav-tab<?php echo $tab === $key ? ' nav-tab-active' : ''; ?>"
                            href="<?php echo esc_url( add_query_arg( 'page', $this->settings_slug( $key ), admin_url( 'admin.php' ) ) ); ?>"
                            <?php if ( $tab === $key ) echo 'aria-current="page"'; ?>><?php echo esc_html( $label ); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div id="tab-content"><?php $this->render_settings_tab( $tab, 0 ); ?></div>
            </div>
            <?php
        }

        public function ajax_load_tab_content() {
            if (!caatc_is_post_request()) wp_send_json_error(array(), 405);
            check_ajax_referer( 'caatc_admin_settings', '_ajax_nonce' );
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_die( esc_html__( 'Permission denied', 'cart-tools-for-woocommerce' ), '', array( 'response' => 403 ) );
            }

            $tab     = caatc_post_token( 'tab' );
            $days = isset($_POST['days']) && is_scalar($_POST['days']) ? absint($_POST['days']) : 0;
            if (!in_array($days, array(0,1,7,30), true)) $days = 0;
            if ( '1' === caatc_post_token('reset_stats') && 'statistics' === $tab ) {
                if (!$this->reset_statistics()) {
                    wp_die(esc_html__('Statistics could not be reset.', 'cart-tools-for-woocommerce'), '', array('response' => 500));
                }
            }
            $this->render_settings_tab($tab, $days);
            wp_die();
        }

        private function render_settings_tab( $tab, $days ) {
            $options = caatc_get_options();
            $stats = $tab === 'statistics' ? $this->get_statistics($days) : array();

            if ( 'designer' === $tab ) {
                require_once __DIR__ . '/designer-admin.php';
                caatc_render_designer( $options );
                return;
            }

            if ($tab === 'popup-settings') {
                $button_designs = caatc_single_button_designs();
                $enable_stock_display   = ! empty($options['enable_stock_display']);
                $out_of_stock_behavior  = isset($options['out_of_stock_behavior']) ? $options['out_of_stock_behavior'] : 'disable';
                $out_of_stock_text      = isset($options['out_of_stock_text']) ? $options['out_of_stock_text'] : __( 'Unavailable', 'cart-tools-for-woocommerce' );
                $in_stock_text          = isset($options['in_stock_text']) ? $options['in_stock_text'] : 'In den Warenkorb';

                ?>
                <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=caatc-designer' ) ); ?>"><?php esc_html_e( 'Open the visual designer', 'cart-tools-for-woocommerce' ); ?></a>
                <?php if ( $options['designer_popup'] || $options['designer_button'] || $options['designer_drawer'] ) : ?>
                    &mdash; <?php esc_html_e( 'Active designer styles take priority over the corresponding appearance settings below.', 'cart-tools-for-woocommerce' ); ?>
                <?php endif; ?></p>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="popup-settings">
                    <input type="hidden" name="caatc_popup_editor" value="5">

                    <h3><?php esc_html_e('Popup and button text', 'cart-tools-for-woocommerce'); ?></h3>
                    <p class="description"><?php esc_html_e('Cart Tools works with product pages, product lists and WooCommerce product blocks.', 'cart-tools-for-woocommerce'); ?></p>
                    <table class="form-table">
                        <tr>
                            <th><label for="popup_heading"><?php esc_html_e('Popup heading', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="popup_heading" name="caatc_options[popup_heading]" value="<?php echo esc_attr($options['popup_heading']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="popup_message"><?php esc_html_e('Popup message', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <textarea id="popup_message" name="caatc_options[popup_message]" rows="5" class="large-text code"><?php echo esc_textarea($options['popup_message']); ?></textarea>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="button_view_cart"><?php esc_html_e('View cart button text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="button_view_cart" name="caatc_options[button_view_cart]" value="<?php echo esc_attr($options['button_view_cart']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="button_checkout"><?php esc_html_e('Checkout button text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="button_checkout" name="caatc_options[button_checkout]" value="<?php echo esc_attr($options['button_checkout']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="button_continue_shopping"><?php esc_html_e('Continue shopping button text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="button_continue_shopping" name="caatc_options[button_continue_shopping]" value="<?php echo esc_attr($options['button_continue_shopping']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="button_add_to_cart_text"><?php esc_html_e('Add to cart button text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="button_add_to_cart_text" name="caatc_options[button_add_to_cart_text]" value="<?php echo esc_attr($options['button_add_to_cart_text']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e( 'Leave blank to use the product’s own button label.', 'cart-tools-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                    </table>

                    <h3><?php esc_html_e( 'Appearance', 'cart-tools-for-woocommerce' ); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="caatc-cart-skin"><?php esc_html_e( 'Popup and side cart design', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td><select id="caatc-cart-skin" name="caatc_options[cart_skin]">
                                <option value="neutral" <?php selected( $options['cart_skin'], 'neutral' ); ?>><?php esc_html_e( 'Neutral', 'cart-tools-for-woocommerce' ); ?></option>
                                <option value="maritime" <?php selected( $options['cart_skin'], 'maritime' ); ?>><?php esc_html_e( 'Maritime', 'cart-tools-for-woocommerce' ); ?></option>
                            </select></td>
                        </tr>
                        <tr>
                            <th><label for="caatc-variation-auto"><?php esc_html_e( 'Preselect variations', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td><label><input type="checkbox" id="caatc-variation-auto" name="caatc_options[auto_select_variation]" value="1" <?php checked( $options['auto_select_variation'] ); ?>>
                                <?php esc_html_e( 'Select the first purchasable variation automatically', 'cart-tools-for-woocommerce' ); ?></label></td>
                        </tr>
                    </table>
                    <h3><?php esc_html_e( 'Add to cart button design', 'cart-tools-for-woocommerce' ); ?></h3>
                    <p><?php esc_html_e( 'The neutral design also applies to buttons in product lists and WooCommerce blocks. All designs use the theme’s font.', 'cart-tools-for-woocommerce' ); ?></p>
                    <table class="form-table"><tr>
                        <th><label for="single_button_design"><?php esc_html_e( 'Button style', 'cart-tools-for-woocommerce' ); ?></label></th>
                        <td>
                            <select id="single_button_design" name="caatc_options[single_button_design]" aria-describedby="caatc-design-description">
                                <?php foreach ( $button_designs as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr($key); ?>" <?php selected( $options['single_button_design'], $key ); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description" id="caatc-design-description"><?php esc_html_e( 'The shimmer passes over the button every six seconds. Customers who prefer reduced motion see a still button.', 'cart-tools-for-woocommerce' ); ?></p>
                            <div class="caatc-button-examples" aria-label="<?php esc_attr_e( 'Design preview', 'cart-tools-for-woocommerce' ); ?>">
                              <span class="caatc-button-example caatc-example-leuchtturm"><?php esc_html_e( 'Add to cart', 'cart-tools-for-woocommerce' ); ?> <b>→</b></span>
                              <span class="caatc-button-example caatc-example-welle"><?php esc_html_e( 'Add to cart', 'cart-tools-for-woocommerce' ); ?> <b>→</b></span>
                              <span class="caatc-button-example caatc-example-plakette"><?php esc_html_e( 'Add to cart', 'cart-tools-for-woocommerce' ); ?> <b>→</b></span>
                              <span class="caatc-button-example caatc-example-kompakt"><?php esc_html_e( 'Add to cart', 'cart-tools-for-woocommerce' ); ?> <b>→</b></span>
                              <?php foreach ( array( 'maritime', 'shimmer' ) as $design ) : ?>
                                  <figure>
                                      <span class="caatc-button-example caatc-example-<?php echo esc_attr($design); ?>"><?php echo esc_html($options['button_add_to_cart_text'] ?: __('Add to cart', 'cart-tools-for-woocommerce')); ?></span>
                                      <figcaption><?php echo esc_html($button_designs[$design]); ?></figcaption>
                                  </figure>
                              <?php endforeach; ?>
                            </div>
                        </td>
                    </tr></table>

                    <h3><?php esc_html_e('Stock and button behavior', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="enable_stock_display"><?php esc_html_e('Show stock status', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="checkbox" id="enable_stock_display" name="caatc_options[enable_stock_display]" value="1" <?php checked($enable_stock_display, true); ?>>
                                <p class="description"><?php esc_html_e('Display the stock status and choose how the button behaves for out-of-stock variations.', 'cart-tools-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <?php require_once __DIR__ . '/stock-settings.php'; caatc_render_stock_settings($options); ?>
                        <tr>
                            <th><label><?php esc_html_e('Out-of-stock variations', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <label>
                                    <input type="radio" name="caatc_options[out_of_stock_behavior]" value="hide" <?php checked($out_of_stock_behavior, 'hide'); ?>>
                                    <?php esc_html_e('Hide button', 'cart-tools-for-woocommerce'); ?>
                                </label><br>
                                <label>
                                    <input type="radio" name="caatc_options[out_of_stock_behavior]" value="disable" <?php checked($out_of_stock_behavior, 'disable'); ?>>
                                    <?php esc_html_e('Disable button', 'cart-tools-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="out_of_stock_text"><?php esc_html_e('Out-of-stock variation text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="out_of_stock_text" name="caatc_options[out_of_stock_text]" value="<?php echo esc_attr($options['out_of_stock_text']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="in_stock_text"><?php esc_html_e('In-stock variation text', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="in_stock_text" name="caatc_options[in_stock_text]" value="<?php echo esc_attr($options['in_stock_text']); ?>" class="regular-text">
                            </td>
                        </tr>
                    </table>

                    <h3><?php esc_html_e('Popup appearance', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="popup_width"><?php esc_html_e('Popup width', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="popup_width" name="caatc_options[popup_width]" value="<?php echo esc_attr($options['popup_width']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="popup_bg_color"><?php esc_html_e('Background color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="popup_bg_color" name="caatc_options[popup_bg_color]" value="<?php echo esc_attr($options['popup_bg_color']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="popup_text_color"><?php esc_html_e('Text color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="popup_text_color" name="caatc_options[popup_text_color]" value="<?php echo esc_attr($options['popup_text_color']); ?>" class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th><label for="popup_button_color"><?php esc_html_e('Button color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="text" id="popup_button_color" name="caatc_options[popup_button_color]" value="<?php echo esc_attr($options['popup_button_color']); ?>" class="regular-text">
                            </td>
                        </tr>
                    </table>

                    <h3><?php esc_html_e('Popup behavior', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="caatc-cart-display"><?php esc_html_e( 'Header cart icon action', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td>
                                <select id="caatc-cart-display" name="caatc_options[cart_display_mode]">
                                    <option value="side_cart" <?php selected($options['cart_display_mode'], 'side_cart'); ?>><?php esc_html_e( 'Open the side cart', 'cart-tools-for-woocommerce' ); ?></option>
                                    <option value="theme" <?php selected($options['cart_display_mode'], 'theme'); ?>><?php esc_html_e( 'Use the theme’s cart', 'cart-tools-for-woocommerce' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'Choose what opens when a customer clicks the cart icon in your header. Select Theme to keep your current cart links.', 'cart-tools-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="enable_popup"><?php esc_html_e( 'Show confirmation after adding to cart', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td>
                                <input type="checkbox" id="enable_popup" name="caatc_options[enable_popup]" value="1" <?php checked($options['enable_popup'], true); ?>>
                                <p class="description"><?php esc_html_e( 'Show the popup after WooCommerce adds an item. If your shop redirects customers to the cart, they go straight there.', 'cart-tools-for-woocommerce' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" id="caatc-payment-icons-setting"><?php esc_html_e( 'Payment method icons', 'cart-tools-for-woocommerce' ); ?></th>
                            <td><fieldset aria-labelledby="caatc-payment-icons-setting" aria-describedby="caatc-payment-icons-help">
                                <label><input type="checkbox" name="caatc_options[show_popup_payment_icons]" value="1" <?php checked( $options['show_popup_payment_icons'] ); ?>>
                                    <?php esc_html_e( 'Show in the confirmation popup', 'cart-tools-for-woocommerce' ); ?></label><br>
                                <label><input type="checkbox" name="caatc_options[show_side_cart_payment_icons]" value="1" <?php checked( $options['show_side_cart_payment_icons'] ); ?>>
                                    <?php esc_html_e( 'Show in the plugin’s side cart', 'cart-tools-for-woocommerce' ); ?></label>
                                <p class="description" id="caatc-payment-icons-help"><?php esc_html_e( 'Show payment methods WooCommerce currently offers for this cart. Availability may change with the shipping address or method.', 'cart-tools-for-woocommerce' ); ?></p>
                            </fieldset></td>
                        </tr>
                        <tr>
                            <th><label for="test_popup_layout"><?php esc_html_e( 'Compare the previous and current popups', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td><label><input type="checkbox" id="test_popup_layout" name="caatc_options[test_popup_layout]" value="1" <?php checked($options['test_popup_layout'], true); ?>> <?php esc_html_e( 'Enable A/B test', 'cart-tools-for-woocommerce' ); ?></label>
                            <p class="description"><?php esc_html_e( 'Assign new carts to either layout with equal probability for the life of the cart. When testing is off, new carts use the current layout.', 'cart-tools-for-woocommerce' ); ?></p></td>
                        </tr><tr>
                            <th><label for="enable_popup_auto_close"><?php esc_html_e('Close automatically', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="checkbox" id="enable_popup_auto_close" name="caatc_options[enable_popup_auto_close]" value="1" <?php checked($options['enable_popup_auto_close'], true); ?>>
                                <input type="number" min="1" id="popup_auto_close_delay" name="caatc_options[popup_auto_close_delay]" value="<?php echo (int)$options['popup_auto_close_delay']; ?>" class="small-text">
                                <p class="description"><?php esc_html_e('How long should the popup stay open?', 'cart-tools-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="enable_popup_close_on_outside_click"><?php esc_html_e('Close when clicking outside', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <input type="checkbox" id="enable_popup_close_on_outside_click" name="caatc_options[enable_popup_close_on_outside_click]" value="1" <?php checked($options['enable_popup_close_on_outside_click'], true); ?>>
                            </td>
                        </tr>
                    </table>
                    <input type="hidden" name="caatc_popup_complete" value="">
                    <p><button class="button button-primary" id="save-settings"><?php esc_html_e('Save settings', 'cart-tools-for-woocommerce'); ?></button></p>
                </form>
                <?php
            }
            elseif ($tab === 'product-payment-settings') {
                require __DIR__ . '/product-payment-settings.php';
            }
            elseif ($tab === 'delivery-settings') {
                ?>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="delivery-settings">
                    <h3><?php esc_html_e('Delivery times on product pages', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Display', 'cart-tools-for-woocommerce'); ?></th>
                            <td><label><input type="checkbox" name="caatc_options[enable_delivery_display]" value="1" <?php checked($options['enable_delivery_display']); ?>>
                                <?php esc_html_e('Show delivery time', 'cart-tools-for-woocommerce'); ?></label></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Delivery animation', 'cart-tools-for-woocommerce'); ?></th>
                            <td>
                                <input type="hidden" name="caatc_options[enable_delivery_film]" value="0">
                                <label><input type="checkbox" name="caatc_options[enable_delivery_film]" value="1" <?php checked($options['enable_delivery_film']); ?> aria-describedby="caatc-delivery-film-help">
                                    <?php esc_html_e('Show the forklift animation', 'cart-tools-for-woocommerce'); ?></label>
                                <p class="description" id="caatc-delivery-film-help"><?php esc_html_e('Show the delivery video below the delivery time. Customers can click the preview to watch it.', 'cart-tools-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="caatc-delivery-text"><?php esc_html_e('Delivery time for in-stock products', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="caatc-delivery-text" class="regular-text" name="caatc_options[delivery_text]" value="<?php echo esc_attr($options['delivery_text']); ?>" placeholder="<?php esc_attr_e('e.g. 2–3 business days', 'cart-tools-for-woocommerce'); ?>" aria-describedby="caatc-delivery-text-help">
                                <p class="description" id="caatc-delivery-text-help"><?php esc_html_e('Shown for in-stock products and variations that require shipping. Leave blank to hide it for in-stock items.', 'cart-tools-for-woocommerce'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="caatc-delivery-backorder"><?php esc_html_e('Delivery time for backorders (optional)', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="caatc-delivery-backorder" class="regular-text" name="caatc_options[delivery_backorder_text]" value="<?php echo esc_attr($options['delivery_backorder_text']); ?>">
                                <p class="description"><?php esc_html_e('Leave blank to hide the notice for backordered items.', 'cart-tools-for-woocommerce'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="caatc-delivery-heading"><?php esc_html_e('Heading', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="caatc-delivery-heading" class="regular-text" name="caatc_options[delivery_heading]" value="<?php echo esc_attr($options['delivery_heading']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="caatc-delivery-position"><?php esc_html_e('Position', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><select id="caatc-delivery-position" name="caatc_options[delivery_position]">
                                <option value="before" <?php selected($options['delivery_position'], 'before'); ?>><?php esc_html_e('Above the add-to-cart form', 'cart-tools-for-woocommerce'); ?></option>
                                <option value="after" <?php selected($options['delivery_position'], 'after'); ?>><?php esc_html_e('Directly below the add-to-cart button', 'cart-tools-for-woocommerce'); ?></option>
                            </select></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="caatc-delivery-width"><?php esc_html_e('Display width', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><select id="caatc-delivery-width" name="caatc_options[delivery_width]">
                                <option value="controls" <?php selected($options['delivery_width'], 'controls'); ?>><?php esc_html_e('Align with the quantity and add-to-cart controls', 'cart-tools-for-woocommerce'); ?></option>
                                <option value="column" <?php selected($options['delivery_width'], 'column'); ?>><?php esc_html_e('Use the full column width', 'cart-tools-for-woocommerce'); ?></option>
                                <option value="compact" <?php selected($options['delivery_width'], 'compact'); ?>><?php esc_html_e('Fit the text', 'cart-tools-for-woocommerce'); ?></option>
                            </select></td>
                        </tr>
                    </table>
                    <p><button type="submit" class="button button-primary" id="save-settings"><?php esc_html_e('Save settings', 'cart-tools-for-woocommerce'); ?></button></p>
                </form>
                <?php
            }
            elseif ($tab === 'performance-settings') {
                ?>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="performance-settings">
                    <h3><?php esc_html_e('Performance settings', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <?php
                        $labels = array('fragment_mode' => __( 'Mini-cart', 'cart-tools-for-woocommerce' ), 'local_statistics_mode' => __( 'Internal statistics', 'cart-tools-for-woocommerce' ));
                        $descriptions = array(
                            'fragment_mode' => __( 'Detect the mini-cart on the product page. Classic widgets and additional theme fragments continue to receive HTML updates.', 'cart-tools-for-woocommerce' ),
                            'local_statistics_mode' => __( 'Basic counts cart attempts and successful additions. Detailed also counts popup clicks and links each cart to its completed order. These records stay in your shop. Both modes need statistics consent from your cookie banner.', 'cart-tools-for-woocommerce' ),
                        );
                        foreach (caatc_performance_choices() as $key => $choices) : ?>
                        <tr>
                            <th><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($labels[$key]); ?></label></th>
                            <td><select id="<?php echo esc_attr($key); ?>" name="caatc_options[<?php echo esc_attr($key); ?>]">
                                <?php foreach ($choices as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($options[$key], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select><p class="description"><?php echo esc_html($descriptions[$key]); ?></p></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr>
                            <th><label for="enable_remove_hooks"><?php esc_html_e('Hide WooCommerce’s sale badge, product metadata, recommendations, list ratings and cross-sells', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_remove_hooks" name="caatc_options[enable_remove_hooks]" value="1" <?php checked($options['enable_remove_hooks'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_cache_products"><?php esc_html_e('Cache product data', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_cache_products" name="caatc_options[enable_cache_products]" value="1" <?php checked($options['enable_cache_products'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_minimize_cart_data"><?php esc_html_e('Minimize add-to-cart request data', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_minimize_cart_data" name="caatc_options[enable_minimize_cart_data]" value="1" <?php checked($options['enable_minimize_cart_data'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_dequeue_non_shop"><?php esc_html_e('Remove unused scripts outside shop pages', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_dequeue_non_shop" name="caatc_options[enable_dequeue_non_shop]" value="1" <?php checked($options['enable_dequeue_non_shop'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_reduce_heartbeat"><?php esc_html_e('Set the cart and checkout heartbeat to 60 seconds', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_reduce_heartbeat" name="caatc_options[enable_reduce_heartbeat]" value="1" <?php checked($options['enable_reduce_heartbeat'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_lazy_load_cart_images"><?php esc_html_e('Lazy-load cart images', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_lazy_load_cart_images" name="caatc_options[enable_lazy_load_cart_images]" value="1" <?php checked($options['enable_lazy_load_cart_images'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_session_optimization"><?php esc_html_e('Limit cart sessions to 24 hours', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_session_optimization" name="caatc_options[enable_session_optimization]" value="1" <?php checked($options['enable_session_optimization'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_hide_minicart_on_cart"><?php esc_html_e('Hide the mini-cart on the cart page', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_hide_minicart_on_cart" name="caatc_options[enable_hide_minicart_on_cart]" value="1" <?php checked($options['enable_hide_minicart_on_cart'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_memory_store_sessions"><?php esc_html_e('Preload cart-session product data in the object cache', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_memory_store_sessions" name="caatc_options[enable_memory_store_sessions]" value="1" <?php checked($options['enable_memory_store_sessions'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_dns_prefetch"><?php esc_html_e('Prefetch DNS for payment services', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_dns_prefetch" name="caatc_options[enable_dns_prefetch]" value="1" <?php checked($options['enable_dns_prefetch'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_checkout_preload"><?php esc_html_e('Prefetch the checkout page', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_checkout_preload" name="caatc_options[enable_checkout_preload]" value="1" <?php checked($options['enable_checkout_preload'], true); ?>>
                            <p class="description"><?php esc_html_e( 'Off by default. Prefetching can send a full checkout page request while the customer is still viewing the cart.', 'cart-tools-for-woocommerce' ); ?></p></td>
                        </tr>
                        <tr>
                            <th><label for="enable_critical_css"><?php esc_html_e('Inline critical CSS', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_critical_css" name="caatc_options[enable_critical_css]" value="1" <?php checked($options['enable_critical_css'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_async_defer_scripts"><?php esc_html_e('Defer the plugin’s cart script', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_async_defer_scripts" name="caatc_options[enable_async_defer_scripts]" value="1" <?php checked($options['enable_async_defer_scripts'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_memory_store_integration"><?php esc_html_e( 'Use a separate object-cache group for recommendations', 'cart-tools-for-woocommerce' ); ?></label></th>
                            <td><input type="checkbox" id="enable_memory_store_integration" name="caatc_options[enable_memory_store_integration]" value="1" <?php checked($options['enable_memory_store_integration'], true); ?>>
                            <p class="description"><?php esc_html_e( 'WordPress normally stores recommendation candidates in transients and automatically uses a persistent object cache when available.', 'cart-tools-for-woocommerce' ); ?></p></td>
                        </tr>
                        <tr>
                            <th><label for="enable_lazy_load_recommendations"><?php esc_html_e('Lazy-load recommendation images', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_lazy_load_recommendations" name="caatc_options[enable_lazy_load_recommendations]" value="1" <?php checked($options['enable_lazy_load_recommendations'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_conditional_script_loading"><?php esc_html_e('Limit scripts to recognized product pages and lists', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_conditional_script_loading" name="caatc_options[enable_conditional_script_loading]" value="1" <?php checked($options['enable_conditional_script_loading'], true); ?>></td>
                        </tr>
                    </table>
                    <p><button class="button button-primary" id="save-settings"><?php esc_html_e('Save settings', 'cart-tools-for-woocommerce'); ?></button></p>
                </form>
                <?php
            }
            elseif ($tab === 'checkout-optimizations') {
                ?>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="checkout-optimizations">
                    <h3><?php esc_html_e('Checkout', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="enable_remove_checkout_scripts"><?php esc_html_e('Remove Contact Form 7 assets from classic checkout when there is no form', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_remove_checkout_scripts" name="caatc_options[enable_remove_checkout_scripts]" value="1" <?php checked($options['enable_remove_checkout_scripts'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_optimize_checkout_fields"><?php esc_html_e('Hide optional company, phone and order notes fields', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_optimize_checkout_fields" name="caatc_options[enable_optimize_checkout_fields]" value="1" <?php checked($options['enable_optimize_checkout_fields'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_checkout_dns_prefetch"><?php esc_html_e('Prefetch DNS for payment providers', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_checkout_dns_prefetch" name="caatc_options[enable_checkout_dns_prefetch]" value="1" <?php checked($options['enable_checkout_dns_prefetch'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="enable_checkout_async_payments"><?php esc_html_e('Preconnect to active payment services at checkout', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_checkout_async_payments" name="caatc_options[enable_checkout_async_payments]" value="1" <?php checked($options['enable_checkout_async_payments'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="remove_cross_sells_at_checkout"><?php esc_html_e('Hide WooCommerce cart cross-sells', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="remove_cross_sells_at_checkout" name="caatc_options[remove_cross_sells_at_checkout]" value="1" <?php checked($options['remove_cross_sells_at_checkout'], true); ?> aria-describedby="caatc-cross-sells-description">
                                <p class="description" id="caatc-cross-sells-description"><?php esc_html_e('Hide WooCommerce’s additional recommendations in the classic and block carts. WooCommerce also skips preparing those cross-sells on cart updates and at block checkout.', 'cart-tools-for-woocommerce'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="remove_shipping_calculator"><?php esc_html_e('Remove the shipping calculator', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="remove_shipping_calculator" name="caatc_options[remove_shipping_calculator]" value="1" <?php checked($options['remove_shipping_calculator'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="remove_coupon_field"><?php esc_html_e('Remove the coupon field', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="remove_coupon_field" name="caatc_options[remove_coupon_field]" value="1" <?php checked($options['remove_coupon_field'], true); ?>></td>
                        </tr>
                        <tr>
                            <th><label for="reduce_ajax_recalc"><?php esc_html_e('Skip recalculation for name fields and order notes at classic checkout', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="reduce_ajax_recalc" name="caatc_options[reduce_ajax_recalc]" value="1" <?php checked($options['reduce_ajax_recalc'], true); ?>></td>
                        </tr>
                        <?php foreach (array('ga4_opt_in'=>__( 'Send GA4 events', 'cart-tools-for-woocommerce' ), 'meta_opt_in'=>__( 'Send Meta Pixel events', 'cart-tools-for-woocommerce' )) as $name=>$label) : ?>
                        <tr><th><label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input type="checkbox" id="<?php echo esc_attr($name); ?>" name="caatc_options[<?php echo esc_attr($name); ?>]" value="1" <?php checked($options[$name]); ?>></td></tr>
                        <?php endforeach; ?>
                    </table>
                    <p class="description"><?php esc_html_e( 'These options use the Google Analytics and Meta Pixel tags already set up in your shop. Cart and checkout events include product or cart details. Purchase events include the order value and an order identifier. Your cookie banner must share the visitor’s choice with the WP Consent API. GA4 needs statistics consent and Meta needs marketing consent.', 'cart-tools-for-woocommerce' ); ?></p>
                    <p><button class="button button-primary" id="save-settings"><?php esc_html_e('Save settings', 'cart-tools-for-woocommerce'); ?></button></p>
                </form>
                <?php
            }
            elseif ($tab === 'recommendation-settings') {
                ?>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="recommendation-settings">
                    <h3><?php esc_html_e('Recommendation settings', 'cart-tools-for-woocommerce'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label for="enable_recommendations"><?php esc_html_e('Show recommendations', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="checkbox" id="enable_recommendations" name="caatc_options[enable_recommendations]" value="1" <?php checked($options['enable_recommendations'], true); ?>>
                            <p class="description"><?php esc_html_e( 'Load recommendations after the item reaches the cart. The upsell and cross-sell options use the products you picked first.', 'cart-tools-for-woocommerce' ); ?></p></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_type"><?php esc_html_e('Recommendation type', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td>
                                <select id="recommendation_type" name="caatc_options[recommendation_type]">
                                    <option value="related" <?php selected($options['recommendation_type'], 'related'); ?>><?php esc_html_e( 'Related products', 'cart-tools-for-woocommerce' ); ?></option>
                                    <option value="upsell" <?php selected($options['recommendation_type'], 'upsell'); ?>><?php esc_html_e( 'Upsells', 'cart-tools-for-woocommerce' ); ?></option>
                                    <option value="crosssell" <?php selected($options['recommendation_type'], 'crosssell'); ?>><?php esc_html_e( 'Cross-sells', 'cart-tools-for-woocommerce' ); ?></option>
                                    <option value="random" <?php selected($options['recommendation_type'], 'random'); ?>><?php esc_html_e( 'Random', 'cart-tools-for-woocommerce' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_count"><?php esc_html_e('Number of products', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="number" id="recommendation_count" name="caatc_options[recommendation_count]" value="<?php echo (int)$options['recommendation_count']; ?>" class="small-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_title"><?php esc_html_e('Recommendation heading', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_title" name="caatc_options[recommendation_title]" value="<?php echo esc_attr($options['recommendation_title']); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_image_size"><?php esc_html_e('Image size', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_image_size" name="caatc_options[recommendation_image_size]" value="<?php echo esc_attr($options['recommendation_image_size']); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_exclude_ids"><?php esc_html_e('Excluded product IDs', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_exclude_ids" name="caatc_options[recommendation_exclude_ids]" value="<?php echo esc_attr($options['recommendation_exclude_ids']); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_title_color"><?php esc_html_e('Heading color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_title_color" name="caatc_options[recommendation_title_color]" value="<?php echo esc_attr($options['recommendation_title_color']); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_text_color"><?php esc_html_e('Text color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_text_color" name="caatc_options[recommendation_text_color]" value="<?php echo esc_attr($options['recommendation_text_color']); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label for="recommendation_bg_color"><?php esc_html_e('Background color', 'cart-tools-for-woocommerce'); ?></label></th>
                            <td><input type="text" id="recommendation_bg_color" name="caatc_options[recommendation_bg_color]" value="<?php echo esc_attr($options['recommendation_bg_color']); ?>" class="regular-text"></td>
                        </tr>
                    </table>
                    <p><button class="button button-primary" id="save-settings"><?php esc_html_e('Save settings', 'cart-tools-for-woocommerce'); ?></button></p>
                </form>
                <?php
            }
            elseif ($tab === 'statistics') {
                ?>
                <form id="settings-form">
                    <input type="hidden" name="tab" value="statistics">
                    <h3><?php esc_html_e('Statistics', 'cart-tools-for-woocommerce'); ?></h3>
                    <p><?php esc_html_e( 'Current tracking mode:', 'cart-tools-for-woocommerce' ); ?> <strong><?php echo esc_html(caatc_performance_choices()['local_statistics_mode'][$options['local_statistics_mode']]); ?></strong><?php esc_html_e( '. Change this under Performance settings.', 'cart-tools-for-woocommerce' ); ?></p>
                    <p><?php esc_html_e( 'Attempts and additions count classic cart requests handled by the plugin. For WooCommerce blocks, popup reporting uses the cart confirmation.', 'cart-tools-for-woocommerce' ); ?></p>
                    <label><?php esc_html_e( 'Period', 'cart-tools-for-woocommerce' ); ?> <select id="caatc-stat-days">
                    <?php foreach (array(0=>__( 'All time', 'cart-tools-for-woocommerce' ),1=>__( 'Today', 'cart-tools-for-woocommerce' ),7=>__( 'Last 7 days', 'cart-tools-for-woocommerce' ),30=>__( 'Last 30 days', 'cart-tools-for-woocommerce' )) as $value=>$label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($days, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?></select></label>
                    <table class="form-table">
                        <tr>
                            <th><?php esc_html_e( 'Validated cart requests', 'cart-tools-for-woocommerce' ); ?></th><td><?php echo intval($stats['add_attempts']); ?></td>
                        </tr><tr>
                            <th><?php esc_html_e('Successful cart additions', 'cart-tools-for-woocommerce'); ?></th>
                            <td><?php echo intval($stats['button_add_to_cart']); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e('View cart clicks', 'cart-tools-for-woocommerce'); ?></th>
                            <td><?php echo intval($stats['button_view_cart']); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e('Checkout clicks', 'cart-tools-for-woocommerce'); ?></th>
                            <td><?php echo intval($stats['button_checkout']); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e('Continue shopping clicks', 'cart-tools-for-woocommerce'); ?></th>
                            <td><?php echo intval($stats['button_continue_shopping']); ?></td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e('Recommendation clicks', 'cart-tools-for-woocommerce'); ?></th>
                            <td><?php echo intval($stats['recommendation_clicks']); ?></td>
                        </tr>
                    </table>
                    <?php $report = caatc_popup_cart_report($days); $cohort = $report['total'] ?? null; ?>
                    <h3><?php esc_html_e( 'Orders from popup carts', 'cart-tools-for-woocommerce' ); ?></h3>
                    <?php if (is_array($cohort)) : ?>
                    <p><?php /* translators: 1: Number of completed orders, 2: Number of popup carts. */
                    echo esc_html(sprintf(__( '%1$s of %2$s carts resulted in a completed order.', 'cart-tools-for-woocommerce' ),
                        number_format_i18n((int)$cohort['orders']), number_format_i18n((int)$cohort['carts']))); ?></p>
                    <p><strong><?php /* translators: %s: Number of completed orders per 100 popup carts. */
                    echo (int)$cohort['carts'] ? esc_html(sprintf( __( '%s per 100 carts', 'cart-tools-for-woocommerce' ), number_format_i18n(100 * $cohort['orders'] / $cohort['carts'],1))) : esc_html__( 'No carts opened the popup during this period.', 'cart-tools-for-woocommerce' ); ?></strong></p>
                    <p><?php esc_html_e( 'Each cart counts once, on the day it first opened the popup. Its order counts when it first reaches Completed. Records start with version 1.16.', 'cart-tools-for-woocommerce' ); ?></p>
                    <?php $old = $report['variants']['previous'] ?? array('carts' => 0, 'orders' => 0);
                    $new = $report['variants']['new'] ?? array('carts' => 0, 'orders' => 0);
                    if ($old && $new && ($old['carts'] || $new['carts'])) : ?>
                    <h4><?php esc_html_e( 'A/B test for this period', 'cart-tools-for-woocommerce' ); ?></h4>
                    <table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Popup', 'cart-tools-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Carts', 'cart-tools-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Completed orders', 'cart-tools-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Per 100 carts', 'cart-tools-for-woocommerce' ); ?></th></tr></thead><tbody>
                    <?php foreach (array(__( 'Previous', 'cart-tools-for-woocommerce' )=>$old, __( 'New', 'cart-tools-for-woocommerce' )=>$new) as $label=>$row) : ?>
                        <tr><th><?php echo esc_html($label); ?></th><td><?php echo absint($row['carts']); ?></td><td><?php echo absint($row['orders']); ?></td>
                        <td><?php echo $row['carts'] ? esc_html(number_format_i18n(100 * $row['orders'] / $row['carts'],1)) : '–'; ?></td></tr>
                    <?php endforeach; ?></tbody></table>
                    <?php endif; ?>
                    <?php else : ?><p><?php esc_html_e( 'This report is currently unavailable.', 'cart-tools-for-woocommerce' ); ?></p><?php endif; ?>
                    <p>
                        <button class="button" id="reset-stats"><?php esc_html_e('Reset statistics', 'cart-tools-for-woocommerce'); ?></button>
                    </p>
                </form>

                <?php
            }
            else {
                echo '<p>' . esc_html__( 'Invalid settings tab.', 'cart-tools-for-woocommerce' ) . '</p>';
            }

        }

        // -------------------------------------------------------------------
        // AJAX: Einstellungen speichern
        // -------------------------------------------------------------------
        public function ajax_save_settings() {
            if (!caatc_is_post_request()) wp_send_json_error(array(), 405);
            check_ajax_referer( 'caatc_admin_settings', '_ajax_nonce' );
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_send_json_error( array('message' => __('Permission denied', 'cart-tools-for-woocommerce')), 403 );
            }

            $raw_data = isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- URL-encoded envelope; each decoded setting is validated below.
            parse_str( $raw_data, $form_data );
            $tab           = isset($form_data['tab']) && is_string($form_data['tab']) ? sanitize_key($form_data['tab']) : '';
            $input         = isset($form_data['caatc_options']) && is_array($form_data['caatc_options']) ? $form_data['caatc_options'] : array();
            $current_opts  = caatc_get_options(); // Aktuell + Defaults

            if (!array_key_exists($tab, $this->settings_tabs()) || 'statistics' === $tab) {
                wp_send_json_error(array('message' => __('Invalid settings tab.', 'cart-tools-for-woocommerce')), 400);
            }
            $before_save = $current_opts;
            if (array_filter($input, static function ($value) { return !is_scalar($value); })) {
                wp_send_json_error(array('message' => __( 'Invalid input.', 'cart-tools-for-woocommerce' )), 400);
            }

            if ( 'designer' === $tab ) {
                $revision = $form_data['caatc_designer_revision'] ?? '';
                if ( ! is_string( $revision ) || ! hash_equals( caatc_designer_revision( $current_opts ), $revision ) ) {
                    wp_send_json_error( array( 'message' => __( 'The design was changed elsewhere. Reload this page to edit the latest version.', 'cart-tools-for-woocommerce' ) ), 409 );
                }
                $changes = caatc_designer_form_changes( $input, $current_opts );
                if ( is_wp_error( $changes ) ) wp_send_json_error( array( 'message' => $changes->get_error_message() ), 400 );
                $current_opts = array_replace( $current_opts, $changes );
            }

            // Popup-Settings
            if ($tab === 'popup-settings') {
                $form_keys = array('popup_heading','popup_message','button_view_cart','button_checkout','button_continue_shopping','button_add_to_cart_text',
                    'popup_width','popup_bg_color','popup_text_color','popup_button_color','out_of_stock_behavior','out_of_stock_text','in_stock_text','popup_auto_close_delay');
                if (array_diff($form_keys, array_keys($input))) {
                    wp_send_json_error(array('message' => __( 'The form is incomplete. Reload the settings.', 'cart-tools-for-woocommerce' )), 400);
                }
                if (isset($form_data['caatc_popup_editor'])) {
                    $editor = $form_data['caatc_popup_editor'];
                    $display_choices = $editor === '2' ? array('popup', 'side_cart') : array('side_cart', 'theme');
                    if (!in_array($editor, array('2', '3', '4', '5'), true) || ($form_data['caatc_popup_complete'] ?? '') !== '1' ||
                        !isset($input['stock_backorder_text'], $input['cart_display_mode'], $form_data['caatc_stock_rows']) ||
                        !is_string($form_data['caatc_stock_rows']) || !in_array($input['cart_display_mode'], $display_choices, true)) {
                        wp_send_json_error(array('message' => __( 'The form is incomplete. Reload the settings and save again.', 'cart-tools-for-woocommerce' )), 400);
                    }
                    require_once __DIR__ . '/stock-settings.php';
                    $rows = json_decode($form_data['caatc_stock_rows']);
                    if (!is_array($rows)) wp_send_json_error(array('message' => __( 'The stock rules could not be read.', 'cart-tools-for-woocommerce' )), 400);
                    $rows = array_map(static function ($row) { return is_object($row) ? (array) $row : null; }, $rows);
                    $rules = caatc_validate_stock_rules($rows);
                    if (is_wp_error($rules)) wp_send_json_error(array('message' => $rules->get_error_message()), 400);
                    $current_opts['stock_thresholds'] = $rules;
                    $current_opts['stock_backorder_text'] = sanitize_text_field($input['stock_backorder_text']);
                    // The old form has no control for header links. Preserve an independent theme selection.
                    if ($editor === '5') {
                        if (!in_array($input['cart_skin'] ?? '', array('neutral', 'maritime'), true)) {
                            wp_send_json_error(array('message' => __('Choose a valid design.', 'cart-tools-for-woocommerce')), 400);
                        }
                        $current_opts['cart_skin'] = $input['cart_skin'];
                        $current_opts['auto_select_variation'] = ($input['auto_select_variation'] ?? '') === '1';
                    }
                    if ($editor !== '2') $current_opts['cart_display_mode'] = $input['cart_display_mode'];
                    if (in_array($editor, array('4', '5'), true)) {
                        $current_opts['show_popup_payment_icons'] = ( $input['show_popup_payment_icons'] ?? '' ) === '1';
                        $current_opts['show_side_cart_payment_icons'] = ( $input['show_side_cart_payment_icons'] ?? '' ) === '1';
                    }
                }
                $current_opts['popup_heading'] = isset($input['popup_heading']) ? sanitize_text_field($input['popup_heading']) : '';
                $current_opts['popup_message'] = isset($input['popup_message']) ? sanitize_textarea_field($input['popup_message']) : '';
                $current_opts['button_view_cart'] = isset($input['button_view_cart']) ? sanitize_text_field($input['button_view_cart']) : '';
                $current_opts['button_checkout'] = isset($input['button_checkout']) ? sanitize_text_field($input['button_checkout']) : '';
                $current_opts['button_continue_shopping'] = isset($input['button_continue_shopping']) ? sanitize_text_field($input['button_continue_shopping']) : '';
                $current_opts['button_add_to_cart_text'] = isset($input['button_add_to_cart_text']) ? sanitize_text_field($input['button_add_to_cart_text']) : '';
                if (isset($input['single_button_design']) && array_key_exists($input['single_button_design'], caatc_single_button_designs())) {
                    $current_opts['single_button_design'] = $input['single_button_design'];
                }

                $current_opts['popup_width'] = isset($input['popup_width']) && preg_match('/^[1-9][0-9]{1,3}(px|%)$/', $input['popup_width']) ? $input['popup_width'] : '500px';
                $current_opts['popup_bg_color'] = isset($input['popup_bg_color']) ? sanitize_hex_color($input['popup_bg_color']) ?: '#ffffff' : '';
                $current_opts['popup_text_color'] = isset($input['popup_text_color']) ? sanitize_hex_color($input['popup_text_color']) ?: '#000000' : '';
                $current_opts['popup_button_color'] = isset($input['popup_button_color']) ? sanitize_hex_color($input['popup_button_color']) ?: '#aa9f7c' : '';

                $current_opts['enable_popup'] = ! empty($input['enable_popup']);
                $current_opts['test_popup_layout'] = !empty($input['test_popup_layout']);
                $current_opts['enable_popup_auto_close'] = ! empty($input['enable_popup_auto_close']);
                $current_opts['popup_auto_close_delay'] = isset($input['popup_auto_close_delay']) ? max(1, min(300, absint($input['popup_auto_close_delay']))) : 5;
                $current_opts['enable_popup_close_on_outside_click'] = ! empty($input['enable_popup_close_on_outside_click']);

                // Lageranzeige und Buttonverhalten
                $current_opts['enable_stock_display']  = ! empty($input['enable_stock_display']);
                $current_opts['out_of_stock_behavior'] = isset($input['out_of_stock_behavior']) && in_array($input['out_of_stock_behavior'], array('hide','disable'), true) ? $input['out_of_stock_behavior'] : 'disable';
                $current_opts['out_of_stock_text']     = isset($input['out_of_stock_text']) ? sanitize_text_field($input['out_of_stock_text']) : __( 'Unavailable', 'cart-tools-for-woocommerce' );
                $current_opts['in_stock_text']         = isset($input['in_stock_text']) ? sanitize_text_field($input['in_stock_text']) : 'In den Warenkorb';
            }

            if ($tab === 'product-payment-settings') {
                $chosen = $input['product_payment_design'] ?? '';
                if ( ! is_string( $chosen ) || ! isset( caatc_product_payment_designs()[ $chosen ] ) ) {
                    wp_send_json_error( array( 'message' => __( 'Choose a payment method design.', 'cart-tools-for-woocommerce' ) ), 400 );
                }
                $current_opts['show_product_payment_icons'] = ( $input['show_product_payment_icons'] ?? '' ) === '1';
                $current_opts['product_payment_design'] = $chosen;
            }
            if ($tab === 'delivery-settings') {
                $required = array('delivery_heading', 'delivery_text', 'delivery_backorder_text', 'delivery_position');
                if (array_diff($required, array_keys($input)) || !in_array($input['delivery_position'], array('before', 'after'), true)) {
                    wp_send_json_error(array('message' => __( 'Reload the delivery settings and save again.', 'cart-tools-for-woocommerce' )), 400);
                }
                if (isset($input['delivery_width'])) {
                    if (!in_array($input['delivery_width'], array('controls', 'column', 'compact'), true)) {
                        wp_send_json_error(array('message' => __( 'Choose a valid width for the delivery notice.', 'cart-tools-for-woocommerce' )), 400);
                    }
                    $current_opts['delivery_width'] = $input['delivery_width'];
                }
                $current_opts['enable_delivery_display'] = !empty($input['enable_delivery_display']);
                if (isset($input['enable_delivery_film'])) {
                    $current_opts['enable_delivery_film'] = '1' === $input['enable_delivery_film'];
                }
                foreach (array('delivery_heading', 'delivery_text', 'delivery_backorder_text') as $key) {
                    $current_opts[$key] = sanitize_text_field($input[$key]);
                }
                $current_opts['delivery_position'] = $input['delivery_position'];
            }

            // Performance-Settings
            if ($tab === 'performance-settings') {
                foreach (caatc_performance_choices() as $key => $choices) {
                    if (isset($input[$key], $choices[$input[$key]])) {
                        $current_opts[$key] = $input[$key];
                    }
                }
                $current_opts['enable_remove_hooks']             = ! empty($input['enable_remove_hooks']);
                $current_opts['enable_cache_products']           = ! empty($input['enable_cache_products']);
                $current_opts['enable_minimize_cart_data']       = ! empty($input['enable_minimize_cart_data']);
                $current_opts['enable_dequeue_non_shop']         = ! empty($input['enable_dequeue_non_shop']);
                $current_opts['enable_reduce_heartbeat']         = ! empty($input['enable_reduce_heartbeat']);
                $current_opts['enable_lazy_load_cart_images']    = ! empty($input['enable_lazy_load_cart_images']);
                $current_opts['enable_session_optimization']     = ! empty($input['enable_session_optimization']);
                $current_opts['enable_hide_minicart_on_cart']    = ! empty($input['enable_hide_minicart_on_cart']);
                $current_opts['enable_memory_store_sessions']    = ! empty($input['enable_memory_store_sessions']);
                $current_opts['enable_dns_prefetch']             = ! empty($input['enable_dns_prefetch']);
                $current_opts['enable_checkout_preload']         = ! empty($input['enable_checkout_preload']);
                $current_opts['enable_critical_css']             = ! empty($input['enable_critical_css']);
                $current_opts['enable_async_defer_scripts']      = ! empty($input['enable_async_defer_scripts']);
                $current_opts['enable_memory_store_integration'] = ! empty($input['enable_memory_store_integration']);
                $current_opts['enable_lazy_load_recommendations'] = ! empty($input['enable_lazy_load_recommendations']);
                $current_opts['enable_conditional_script_loading'] = ! empty($input['enable_conditional_script_loading']);
            }

            // Checkout-Optimizations
            if ($tab === 'checkout-optimizations') {
                $current_opts['enable_remove_checkout_scripts']  = ! empty($input['enable_remove_checkout_scripts']);
                $current_opts['enable_optimize_checkout_fields'] = ! empty($input['enable_optimize_checkout_fields']);
                $current_opts['enable_checkout_dns_prefetch']    = ! empty($input['enable_checkout_dns_prefetch']);
                $current_opts['enable_checkout_async_payments']  = ! empty($input['enable_checkout_async_payments']);
                $current_opts['remove_cross_sells_at_checkout']  = ! empty($input['remove_cross_sells_at_checkout']);
                $current_opts['remove_shipping_calculator']      = ! empty($input['remove_shipping_calculator']);
                $current_opts['remove_coupon_field']             = ! empty($input['remove_coupon_field']);
                $current_opts['ga4_opt_in'] = '1' === ( $input['ga4_opt_in'] ?? '' );
                $current_opts['meta_opt_in'] = '1' === ( $input['meta_opt_in'] ?? '' );
                $current_opts['reduce_ajax_recalc']              = ! empty($input['reduce_ajax_recalc']);
            }

            // Recommendation-Settings
            if ($tab === 'recommendation-settings') {
                $current_opts['enable_recommendations']      = ! empty($input['enable_recommendations']);
                $current_opts['recommendation_type']         = isset($input['recommendation_type']) && in_array($input['recommendation_type'], array('upsell','crosssell','related','random'), true) ? $input['recommendation_type'] : 'related';
                $current_opts['recommendation_count']        = isset($input['recommendation_count']) ? max(1, min(12, absint($input['recommendation_count']))) : 3;
                $current_opts['recommendation_title']        = isset($input['recommendation_title']) ? sanitize_text_field($input['recommendation_title']) : '';
                $current_opts['recommendation_image_size']   = isset($input['recommendation_image_size']) && in_array($input['recommendation_image_size'], array_merge(get_intermediate_image_sizes(), array('full')), true) ? $input['recommendation_image_size'] : 'thumbnail';
                $current_opts['recommendation_exclude_ids']  = isset($input['recommendation_exclude_ids']) ? implode(',', wp_parse_id_list($input['recommendation_exclude_ids'])) : '';
                $current_opts['recommendation_title_color']  = isset($input['recommendation_title_color']) ? sanitize_hex_color($input['recommendation_title_color']) ?: '#ffffff' : '';
                $current_opts['recommendation_text_color']   = isset($input['recommendation_text_color']) ? sanitize_hex_color($input['recommendation_text_color']) ?: '#ffffff' : '';
                $current_opts['recommendation_bg_color']     = isset($input['recommendation_bg_color']) && $input['recommendation_bg_color'] === 'transparent' ? 'transparent' : (sanitize_hex_color($input['recommendation_bg_color'] ?? '') ?: 'transparent');
            }

            if (!in_array($tab, array('popup-settings','designer','product-payment-settings','delivery-settings','performance-settings','checkout-optimizations','recommendation-settings'), true)) {
                wp_send_json_error(array('message' => __( 'Invalid settings section.', 'cart-tools-for-woocommerce' )), 400);
            }
            // Speichern
            // Only persist keys changed by this form. Unrelated locale-dependent
            // defaults stay dynamic when saving another tab.
            $previous = $before_save;
            $stored = get_option('caatc_options', array());
            $stored = is_array($stored) ? $stored : array();
            foreach ($current_opts as $key => $value) {
                if (!array_key_exists($key, $previous) || $previous[$key] !== $value) $stored[$key] = $value;
            }
            $updated = update_option('caatc_options', $stored);
            if ( 'designer' === $tab ) {
                if ( ! $updated && get_option('caatc_options', array()) !== $stored ) {
                    wp_send_json_error( array( 'message' => __( 'Could not save settings.', 'cart-tools-for-woocommerce' ) ), 500 );
                }
                wp_send_json_success( array( 'designer_revision' => caatc_designer_revision( caatc_get_options() ) ) );
            }
            wp_send_json_success();
        }

        /**
         * Theme-safe, independent design of the single-product purchase button.
         * No changes to add-to-cart handlers, variation selection, or popup logic.
         */
        public function enqueue_single_button_design() {
            $options = caatc_get_options();
            if (!empty($options['enable_conditional_script_loading']) && !$this->has_purchase_context(true)) return;
            $design = $options['designer_button'] ? 'designer' : $options['single_button_design'];

            $dependencies = array();
            if ( in_array( $design, array( 'leuchtturm', 'welle', 'plakette', 'kompakt' ), true ) ) {
                wp_enqueue_style( 'caatc-single-button', plugins_url( 'css/single-button.css', CAATC_PLUGIN_FILE ), array(), CAATC_STATIC_ASSET_VERSION );
                wp_add_inline_style( 'caatc-single-button', 'body.single-product{--caatc-btn-design-enabled:1}' );
                $dependencies[] = 'caatc-single-button';
            }
            wp_enqueue_style( 'caatc-product-controls', plugins_url( 'css/product-controls.css', CAATC_PLUGIN_FILE ), $dependencies, CAATC_PRODUCT_CONTROLS_STYLE_VERSION );
            if ( $options['designer_button'] ) {
                wp_add_inline_style( 'caatc-product-controls', caatc_designer_storefront_css( 'button', $options ) );
            }
            add_filter( 'body_class', static function( $classes ) use ( $design ) {
                $classes[] = 'caatc-button-' . $design;
                return $classes;
            } );
        }

        // Buttontext Single Product
        public function change_loop_add_to_cart_text( $text, $product ) {
            if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) return $text;
            return $this->change_add_to_cart_button_text( $text, $product );
        }

        public function change_add_to_cart_button_text( $text, $product = null ) {
            if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) ) return $text;
            $options = caatc_get_options();
            if ( ! empty($options['button_add_to_cart_text']) ) {
                return $options['button_add_to_cart_text'];
            }
            return $text;
        }

        // FRONTEND: Scripts (inkl. Klick-Statistiken)
        private function loop_popup_enabled( $options ) {
            return ! empty( $options['enable_popup'] )
                && 'yes' === get_option( 'woocommerce_enable_ajax_add_to_cart' )
                && 'yes' !== get_option( 'woocommerce_cart_redirect_after_add' )
                && ! is_cart() && ! is_checkout();
        }

        /** Builders, widgets and synced patterns can render product cards outside the queried post's content. */
        public function watch_loop_purchases() {
            if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
                || empty( caatc_get_options()['enable_conditional_script_loading'] ) ) {
                return;
            }
            add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            // Some page builder cards print the finished link without calling WooCommerce's button template.
            add_filter( 'the_content', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            add_filter( 'render_block_woocommerce/product-button', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            add_filter( 'render_block_woocommerce/add-to-cart-with-options', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
        }

        public function on_loop_purchase_link( $html ) {
            if ( $this->frontend_assets_ready || $this->rendered_loop_purchase || did_action( 'wp_print_footer_scripts' ) || ! is_string( $html )
                || doing_filter( 'get_the_excerpt' ) ) return $html;
            // Rendered widgets and synced template parts may live outside post_content.
            if ( false !== strpos( $html, 'add_to_cart_button' ) || false !== strpos( $html, 'add-to-cart=' )
                || false !== strpos( $html, 'woocommerce/product-button' ) ) {
                $this->rendered_loop_purchase = true;
                if ( did_action( 'wp_enqueue_scripts' ) ) $this->enqueue_ajax_add_to_cart_scripts();
            }
            return $html;
        }

        private function has_purchase_context( $include_product_lists = false ) {
            if ( is_product() ) return true;
            if ( $include_product_lists && ( $this->rendered_loop_purchase || is_shop() || is_product_taxonomy()
                || ( is_search() && in_array( get_query_var( 'post_type' ), array( 'product', array( 'product' ) ), true ) ) ) ) {
                return true;
            }
            $post = get_queried_object();
            if ( ! $post instanceof WP_Post ) return false;
            $content = $post->post_content;
            if ( has_shortcode( $content, 'product_page' ) || has_shortcode( $content, 'add_to_cart' )
                || has_block( 'woocommerce/single-product', $post ) || has_block( 'woocommerce/add-to-cart-with-options', $post )
                || has_block( 'woocommerce/add-to-cart-form', $post ) ) return true;
            if ( ! $include_product_lists ) return false;
            if ( false !== strpos( $content, 'add-to-cart=' ) || has_block( 'woocommerce/product-button', $post ) ) return true;

            $shortcodes = array(
                'products', 'product', 'product_category', 'product_attribute', 'recent_products', 'featured_products', 'sale_products',
                'best_selling_products', 'top_rated_products', 'related_products',
            );
            if ( caatc_is_porto_theme() ) {
                $shortcodes = array_merge( $shortcodes, array( 'porto_products', 'porto_product_category', 'porto_tb_archives' ) );
            }
            $shortcodes = apply_filters( 'caatc_product_list_shortcodes', $shortcodes );
            if ( false !== strpos( $content, '[' ) && preg_match_all( '/' . get_shortcode_regex( $shortcodes ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    if ( ( '[' !== $match[1] || ']' !== $match[6] ) && shortcode_exists( $match[2] ) ) return true;
                }
            }
            foreach ( array( 'product-collection', 'all-products', 'handpicked-products', 'product-category', 'products-by-attribute',
                'product-new', 'product-best-sellers', 'product-on-sale', 'product-top-rated' ) as $block ) {
                if ( has_block( 'woocommerce/' . $block, $post ) ) return true;
            }
            return false;
        }

        private function can_load_product_script_early( $product, $options ) {
            if ( empty( $options['enable_popup'] ) || empty( $options['enable_async_defer_scripts'] )
                || ! $product instanceof WC_Product || ! $product->is_type( 'simple' )
                || version_compare( $GLOBALS['wp_version'], '6.3', '<' ) ) {
                return false;
            }
            // Respect sites that deliberately move or delay jQuery itself.
            foreach ( array( 'jquery', 'jquery-core', 'jquery-migrate' ) as $handle ) {
                if ( wp_scripts()->get_data( $handle, 'group' ) || wp_scripts()->get_data( $handle, 'strategy' ) ) {
                    return false;
                }
            }
            return true;
        }

        public function enqueue_ajax_add_to_cart_scripts() {
            if ( $this->frontend_assets_ready ) return;
            $options = caatc_get_options();

            $enable_popup = ! empty($options['enable_popup']);
            $enable_recommendations = ! empty($options['enable_recommendations']);
            $show_payment_icons = !empty($options['show_popup_payment_icons']);
            $enable_conditional_script_loading = ! empty($options['enable_conditional_script_loading']);

            $loop_popup = $this->loop_popup_enabled( $options );
            if ( $enable_conditional_script_loading && ! $this->has_purchase_context( true ) ) return;
            $this->frontend_assets_ready = true;
            remove_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            remove_filter( 'the_content', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            remove_filter( 'render_block_woocommerce/product-button', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );
            remove_filter( 'render_block_woocommerce/add-to-cart-with-options', array( $this, 'on_loop_purchase_link' ), PHP_INT_MAX );

            $enable_cache = ! empty($options['enable_cache_products']);
            $product = is_product() ? ($enable_cache ? $this->get_cached_product(get_queried_object_id()) : wc_get_product(get_queried_object_id())) : false;

            $product_image_url = '';
            $product_name      = '';


            if ( $product && is_a( $product, 'WC_Product' ) ) {
                $img_id = $product->get_image_id();
                $product_image_url = $img_id ? wp_get_attachment_image_url( $img_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src();
                $product_name  = $product->get_name();

            } else {
                $product_image_url = wc_placeholder_img_src();
            }

            $popup_heading = $options['popup_heading'];
            $popup_message = $options['popup_message'];
            $button_view_cart = $options['button_view_cart'];
            $button_checkout = $options['button_checkout'];
            $button_continue_shopping = $options['button_continue_shopping'];

            $enable_popup_auto_close = ! empty($options['enable_popup_auto_close']);
            $popup_auto_close_delay  = isset($options['popup_auto_close_delay']) ? (int)$options['popup_auto_close_delay'] : 5;
            $enable_popup_close_on_outside_click = ! empty($options['enable_popup_close_on_outside_click']);

            // Skript registrieren
            wp_enqueue_script( 'jquery' );
            $early_product_form = $this->can_load_product_script_early( $product, $options );
            $dependencies = array( 'jquery', 'wp-i18n', 'caatc-loop-links' );
            if ( $options['ga4_opt_in'] || $options['meta_opt_in'] || 'off' !== $options['local_statistics_mode'] || $options['test_popup_layout'] ) {
                caatc_register_consent_script();
                $dependencies[] = 'caatc-consent';
            }
            wp_register_script( 'caatc-loop-links', plugins_url( 'js/loop-links.js', CAATC_PLUGIN_FILE ), array(), CAATC_FRONTEND_SCRIPT_VERSION, ! $early_product_form );
            wp_register_script( 'caatc-frontend', plugin_dir_url( CAATC_PLUGIN_FILE ) . 'js/frontend.js', $dependencies, CAATC_FRONTEND_SCRIPT_VERSION, ! $early_product_form );
            wp_set_script_translations( 'caatc-frontend', 'cart-tools-for-woocommerce' );
            wp_enqueue_script( 'caatc-frontend' );
            if (!empty($options['enable_async_defer_scripts'])) {
                wp_script_add_data('caatc-frontend', 'strategy', $early_product_form ? 'async' : 'defer');
            }

            $classic = array();
            $defaults = caatc_get_default_options();
            foreach (caatc_previous_popup_defaults() as $key => $old) {
                $classic[$key] = $options['cart_skin'] === 'maritime' && ($options[$key] === $defaults[$key] || $options[$key] === (caatc_legacy_store_defaults()[$key] ?? null)) ? $old : $options[$key];
            }

            $localize_args = $this->cart_nonce_data() + array(
                'ajax_url'   => admin_url( 'admin-ajax.php' ),
                'cart_endpoint' => WC_AJAX::get_endpoint('caatc_add'),
                'nonce_endpoint' => WC_AJAX::get_endpoint('caatc_nonce'),
                'local_statistics_mode' => $options['local_statistics_mode'] ?? 'off',
                'statistics_endpoint' => WC_AJAX::get_endpoint('caatc_stats'),
                'minimize_request' => !empty($options['enable_minimize_cart_data']),
                'cart_url'   => esc_url_raw( wc_get_cart_url() ),
                'checkout_url' => esc_url_raw( wc_get_checkout_url() ),
                'product_image_url' => esc_url_raw( $product_image_url ),
                'product_name' => $product_name,

                'currency' => get_woocommerce_currency(),
                'product_id' => $product ? $product->get_id() : 0,
                'ga4_opt_in' => !empty($options['ga4_opt_in']),
                'meta_opt_in' => !empty($options['meta_opt_in']),
                'wc_fragments_handler' => wp_script_is('wc-add-to-cart','enqueued'),
                'fragment_mode' => caatc_has_fragment_extensions() || wp_script_is('wc-cart-fragments', 'enqueued')
                    ? 'classic' : $options['fragment_mode'],
                'product_type' => $product ? $product->get_type() : '',
                'product_url' => $product ? $product->get_permalink() : '',
                'block_summary_url' => WC_AJAX::get_endpoint( 'caatc_block_summary' ),
                'early_product_form' => $early_product_form,

                'popup_heading' => $popup_heading,
                'popup_message' => $popup_message,
                'button_view_cart' => $button_view_cart,
                'button_checkout'  => $button_checkout,
                'button_continue_shopping' => $button_continue_shopping,

                'error_message'    => __( 'The product could not be added.', 'cart-tools-for-woocommerce' ),
                'variation_notice' => __( 'Please choose a product variation.', 'cart-tools-for-woocommerce' ),

                'enable_popup'           => $enable_popup,
                'loop_popup'              => $loop_popup,
                'cart_skin'               => $options['designer_popup'] ? 'neutral' : $options['cart_skin'],
                'is_porto'                => caatc_is_porto_theme(),
                'store_base_url'          => home_url('/'),
                'plain_loop_links'        => !is_cart() && !is_checkout() && 'yes' !== get_option('woocommerce_cart_redirect_after_add'),
                'loop_product_endpoint'   => WC_AJAX::get_endpoint( 'caatc_loop_product' ),
                'cart_redirect_after_add' => 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ),
                'test_popup_layout'      => !empty($options['test_popup_layout']),
                'classic_popup'          => array_intersect_key($classic, array_flip(array('popup_heading','popup_message','button_continue_shopping','recommendation_title'))),
                'enable_popup_auto_close'=> $enable_popup_auto_close,
                'popup_auto_close_delay' => $popup_auto_close_delay,
                'enable_popup_close_on_outside_click' => $enable_popup_close_on_outside_click,
                'enable_recommendations' => $enable_recommendations,
                'enable_lazy_load_recommendations' => !empty($options['enable_lazy_load_recommendations']),
                'recommendation_endpoint' => $enable_popup && ($enable_recommendations || $show_payment_icons) ? WC_AJAX::get_endpoint('caatc_recommendations') : '',
                'show_popup_payment_icons' => $show_payment_icons,
                'recommendation_title'   => isset($options['recommendation_title']) ? $options['recommendation_title'] : '',
            );

            wp_add_inline_script('caatc-frontend', 'window.caatcCartTools = ' . wp_json_encode($localize_args, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

            // Styles
            if (!$enable_popup) return;
            wp_register_style( 'caatc-popup', plugins_url('css/popup.css', CAATC_PLUGIN_FILE), array(), CAATC_STATIC_ASSET_VERSION );
            wp_enqueue_style( 'caatc-popup' );
            if ( $show_payment_icons ) caatc_enqueue_payment_icons_style();



            $popup_bg_color     = isset($options['popup_bg_color']) ? $options['popup_bg_color'] : '#ffffff';
            $popup_text_color   = isset($options['popup_text_color']) ? $options['popup_text_color'] : '#000000';
            $popup_button_color = isset($options['popup_button_color']) ? $options['popup_button_color'] : '#333';

            $popup_width = preg_match('/^[1-9][0-9]{1,3}(px|%)$/', (string) $options['popup_width']) ? $options['popup_width'] : '500px';
            $popup_bg_color = sanitize_hex_color($popup_bg_color) ?: '#ffffff';
            $popup_text_color = sanitize_hex_color($popup_text_color) ?: '#000000';
            $popup_button_color = sanitize_hex_color($popup_button_color) ?: '#aa9f7c';
            $rec_heading_color = sanitize_hex_color($options['recommendation_title_color']) ?: '#ffffff';
            $rec_text_color = sanitize_hex_color($options['recommendation_text_color']) ?: '#ffffff';
            $rec_bg_color = $options['recommendation_bg_color'] === 'transparent' ? 'transparent' : (sanitize_hex_color($options['recommendation_bg_color']) ?: 'transparent');
            // Choose the more legible black/white label for the merchant's button colour.
            $hex = ltrim($popup_button_color,'#');
            if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            $channels = array_map(static function($part) {
                $v = hexdec($part) / 255;
                return $v <= .04045 ? $v / 12.92 : pow(($v + .055) / 1.055, 2.4);
            }, str_split($hex,2));
            $checkout_text_color = .2126*$channels[0] + .7152*$channels[1] + .0722*$channels[2] > .179 ? '#000000' : '#ffffff';
            $classic_bg = sanitize_hex_color($classic['popup_bg_color']) ?: '#ffffff';
            $classic_text = sanitize_hex_color($classic['popup_text_color']) ?: '#000000';
            $classic_button = sanitize_hex_color($classic['popup_button_color']) ?: '#aa9f7c';
            $custom_css = "
    #custom_savings_popup { --caatc-popup-width: {$popup_width}; }
    #custom_savings_popup .recommended-products { background: {$rec_bg_color}; }
    #custom_savings_popup .recommended-products h3 { color: {$rec_heading_color}; }
    #custom_savings_popup .recommended-products .rec-title { color: {$rec_text_color}; }
    #custom_savings_popup .custom_popup-content {
        background-color: {$popup_bg_color};
        color: {$popup_text_color};
    }
    #custom_savings_popup:not(.caatc-enhanced) .custom_popup-content { background-color: {$classic_bg}; color: {$classic_text}; }
    #custom_savings_popup:not(.caatc-enhanced) .custom_popup-buttons .custom_button { background-color: {$classic_button}; }
    #custom_savings_popup.caatc-enhanced .custom_popup-buttons .button_checkout {
        background-color: {$popup_button_color};
        color: {$checkout_text_color};
    }
";

            if ( $options['designer_popup'] ) $custom_css .= caatc_designer_storefront_css( 'popup', $options );
            wp_add_inline_style( 'caatc-popup', $custom_css );

            // Das Frontend-Skript wird als eigene, browser-cachebare Datei geladen.
        }

        public function ajax_popup_recommendations() {
            nocache_headers();
            $options = caatc_get_options();
            $with_icons = caatc_post_token('include_payment_icons') === '1';
            $id = caatc_post_integer('product_id', 1);
            $rows = array();
            if (!empty($options['enable_popup']) && !empty($options['enable_recommendations']) &&
                (!$with_icons || false !== $id)) {
                $rows = $this->requested_popup_recommendations($options, $id);
            }
            if ($with_icons) {
                $icons = !empty($options['enable_popup']) && !empty($options['show_popup_payment_icons'])
                    ? caatc_payment_icons_html() : '';
                wp_send_json_success(array('payment_icons' => $icons, 'recommendations' => $rows));
            }
            wp_send_json_success($rows);
        }

        private function requested_popup_recommendations($options, $id) {
            if (!$id || '' === caatc_post_token('token')
                || !check_ajax_referer('caatc_popup_recs_' . $id, 'token', false)) {
                wp_send_json_error(array(), 403);
            }
            $product = wc_get_product($id);
            if (!$product || !$product->is_type(array('simple','variable')) || 'publish' !== $product->get_status() || post_password_required($id)) {
                return array();
            }
            $products = $this->choose_recommendation_products($product, $options['recommendation_type'],
                $options['recommendation_count'], $options['recommendation_exclude_ids']);
            $rows = array();
            foreach ($products as $candidate) {
                $url = esc_url_raw($candidate->get_permalink(), array('https', 'http'));
                if (!$url) continue;
                $image = wp_get_attachment_image_url($candidate->get_image_id(), $options['recommendation_image_size']);
                $rows[] = array(
                    'id' => $candidate->get_id(),
                    'title' => $candidate->get_name(),
                    'url' => $url,
                    'img' => esc_url_raw($image ?: wc_placeholder_img_src(), array('https', 'http')),
                );
            }
            return $rows;
        }

        // Preserve the existing public ID-returning method for external callers.
        public function get_recommended_products($product, $type, $count, $exclude_ids_str) {
            return array_map(static function ($candidate) {
                return $candidate->get_id();
            }, $this->choose_recommendation_products($product, $type, $count, $exclude_ids_str));
        }

        private function choose_recommendation_products($product, $type, $count, $exclude_ids_str) {
            $product_id = $product->get_id();
            $excluded = wp_parse_id_list($exclude_ids_str);
            $excluded[] = $product_id;
            $count = max(1, min(12, absint($count)));
            $options = caatc_get_options();
            $checked = array_fill_keys($excluded, true);
            $chosen = array();
            $language = function_exists('pll_current_language') ? pll_current_language('slug') : apply_filters('wpml_current_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public current-language filter.

            // A shared pool contains IDs only. Recheck access and availability for this visitor.
            $select = function ($ids) use (&$checked, &$chosen, $count, $options, $language) {
                foreach ($ids as $id) {
                    $id = absint($id);
                    if (!$id || isset($checked[$id])) continue;
                    $checked[$id] = true;
                    $candidate = !empty($options['enable_cache_products']) ? $this->get_cached_product($id) : wc_get_product($id);
                    if (!$candidate || $candidate->is_type('variation') || $candidate->get_status() !== 'publish'
                        || get_post_field('post_password', $id, 'raw') !== '' || !$candidate->is_visible()
                        || !$candidate->is_in_stock() || !$candidate->is_purchasable()) continue;
                    if ($language && function_exists('pll_get_post_language') && pll_get_post_language($id, 'slug') !== $language) continue;
                    if ($language && has_filter('wpml_object_id') && (int) apply_filters('wpml_object_id', $id, 'product', false, $language) !== $id) continue; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public translated-object filter.
                    $chosen[] = $candidate;
                    if (count($chosen) >= $count) break;
                }
            };

            if ($type === 'crosssell' || $type === 'upsell') {
                $select($type === 'crosssell' ? $product->get_cross_sell_ids() : $product->get_upsell_ids());
                if (count($chosen) >= $count) return $chosen;
            }

            // Optional shop filters can extend the context, or return false to bypass the shared pool.
            $context = apply_filters('caatc_recommendation_cache_context', array(
                determine_locale(), $language, get_woocommerce_currency(), get_current_user_id(),
                WC()->customer ? WC()->customer->get_shipping_country() : '',
            ), $product, $type);
            $version = WC_Cache_Helper::get_transient_version('product');
            $key = 'caatc_rec_v2_' . md5(wp_json_encode(array($product_id, $type, $count, $excluded, $version, $context)));
            $own_group = !empty($options['enable_memory_store_integration']) && wp_using_ext_object_cache();
            $candidates = false;
            if (false !== $context) {
                $candidates = $own_group ? wp_cache_get($key, 'caatc_recommendations') : get_transient($key);
            }
            if (!is_array($candidates)) {
                $candidates = $this->recommendation_pool($product, $type, max(24, $count * 5), $excluded);
                if (false !== $context) {
                    if ($own_group) wp_cache_set($key, $candidates, 'caatc_recommendations', 10 * MINUTE_IN_SECONDS);
                    else set_transient($key, $candidates, 10 * MINUTE_IN_SECONDS);
                }
            }
            if ($type === 'random') shuffle($candidates);
            $select($candidates);
            return $chosen;
        }

        private function recommendation_pool($product, $type, $limit, $excluded) {
            $product_id = $product->get_id();
            $candidates = array();
            if ($type === 'random') {
                // Random indexed windows avoid sorting the whole catalog with RAND().
                global $wpdb;
                $latest = get_posts(array('post_type' => 'product', 'post_status' => 'publish',
                    'has_password' => false, 'fields' => 'ids', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'DESC'));
                if ($latest) {
                    // WordPress has no ID-cursor parameter. The caller caches the complete ID pool.
                    $window = static function ($first_id) use ($wpdb, $limit) {
                        return $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed window on a cache miss; no ORDER BY RAND() or large OFFSET.
                            "SELECT ID FROM %i WHERE post_type = 'product' AND post_status = 'publish'
                             AND post_password = '' AND ID >= %d ORDER BY ID LIMIT %d",
                            $wpdb->posts, $first_id, $limit
                        ));
                    };
                    for ($i = 0; $i < 3; $i++) {
                        $candidates = array_merge($candidates, $window(wp_rand(1, (int) $latest[0])));
                    }
                    if (count(array_unique($candidates)) < $limit) {
                        $candidates = array_merge($candidates, $window(1));
                    }
                }
            } else {
                $related = wc_get_related_products($product_id, $limit, $excluded);
                $slugs = wp_get_object_terms($product_id, 'product_cat', array('fields'=>'slugs'));
                $category = !$slugs || is_wp_error($slugs) ? array() : $this->eligible_recommendation_ids(
                    $limit, $excluded, static function ($size, $page) use ($slugs) {
                        return wc_get_products(array('status'=>'publish', 'limit'=>$size, 'page'=>$page,
                            'return'=>'ids', 'category'=>$slugs, 'orderby'=>'date ID', 'order'=>'DESC'));
                    }
                );
                $scores = array();
                foreach ($category as $id) $scores[$id] = 5;
                foreach ($related as $id) $scores[$id] = ($scores[$id] ?? 0) + 5;
                $words = preg_split('/[^\p{L}\p{N}]+/u', $product->get_name(), -1, PREG_SPLIT_NO_EMPTY);
                $words = array_filter(array_unique($words), static function ($word) { return strlen($word) >= 4; });
                foreach (array_slice($words, 0, 3) as $word) {
                    $ids = $this->eligible_recommendation_ids($limit, $excluded, static function ($size, $page) use ($word) {
                        return get_posts(array('post_type'=>'product', 'post_status'=>'publish', 'fields'=>'ids',
                            'posts_per_page'=>$size, 'paged'=>$page, 'orderby'=>'date ID', 'order'=>'DESC',
                            'suppress_filters'=>false, 'has_password'=>false, 's'=>$word, 'search_columns'=>array('post_title')));
                    });
                    foreach ($ids as $id) $scores[$id] = ($scores[$id] ?? 0) + 3;
                }
                arsort($scores, SORT_NUMERIC);
                $candidates = array_keys($scores);
            }
            return array_values(array_diff(array_unique(array_map('absint', $candidates)), $excluded));
        }

        /** Collect eligible IDs in catalog order, without sending large exclusion lists to the database. */
        private function eligible_recommendation_ids($limit, $excluded, $fetch_page) {
            $skip = array_fill_keys($excluded, true);
            // At most this many distinct source IDs can be rejected before the requested list is full.
            $scan_limit = $limit + count($skip);
            $size = min(128, $scan_limit);
            $pages = (int) ceil($scan_limit / $size);
            $result = array();
            for ($page = 1; $page <= $pages; $page++) {
                $ids = $fetch_page($size, $page);
                if (!is_array($ids)) break;
                foreach ($ids as $id) {
                    if (isset($skip[$id])) continue;
                    $result[] = $id;
                    $skip[$id] = true;
                    if (count($result) === $limit) return $result;
                }
                if (count($ids) < $size) break;
            }
            return $result;
        }

        public function prepare_loop_popup() {
            if (!caatc_is_post_request() || '' === caatc_post_token('caatc_loop_ticket')) return;
            $options = caatc_get_options();
            if (!$this->loop_popup_enabled($options)) return;
            require_once __DIR__ . '/loop-popup.php';
            caatc_prepare_loop_popup($options, Closure::fromCallable(array($this, 'queue_statistic')));
        }

        private function cart_nonce_data() {
            $action = 'caatc_cart_action';
            $now = time();
            $half_life = (float) apply_filters( 'nonce_life', DAY_IN_SECONDS, $action ) / 2; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Match WordPress's action-specific nonce lifetime.
            $nonce = wp_create_nonce( $action );
            if ( $half_life <= 0 ) {
                return array( 'nonce' => $nonce );
            }
            // WordPress accepts the current and previous tick. This hint can start a
            // read just before expiry. Only check_ajax_referer() authorizes a write.
            $expiry = ( ceil( $now / $half_life ) + 1 ) * $half_life;
            $refresh_at = (int) floor( $expiry - min( 30, floor( $half_life / 4 ) ) );
            return array(
                'nonce'            => $nonce,
                'nonce_refresh_at' => $refresh_at,
                'nonce_refresh_in' => max( 0, $refresh_at - $now ),
            );
        }

        public function cart_nonce() {
            nocache_headers();
            wp_send_json_success( $this->cart_nonce_data() );
        }

        public function ajax_add_to_cart_handler() {
            if (!caatc_is_post_request()) wp_send_json_error(array(), 405);
            $handler_started = microtime(true);
            if (!check_ajax_referer('caatc_cart_action', 'nonce', false)) {
                wp_send_json_error(array('code'=>'expired_nonce', 'message' => __( 'Reload the product page and try again.', 'cart-tools-for-woocommerce' )), 403);
            }
            $statistics_options = caatc_get_options();
            $statistics_mode = $statistics_options['local_statistics_mode'] ?? 'off';
            if ($statistics_mode !== 'off') $this->queue_statistic('add_attempts');
            foreach (array('product_id','variation_id','quantity') as $key) {
                if (isset($_POST[$key]) && !is_scalar($_POST[$key])) {
                    wp_send_json_error(array('message' => __( 'Invalid product selection.', 'cart-tools-for-woocommerce' )), 400);
                }
            }
            if (function_exists('wc_load_cart') && function_exists('WC') && !WC()->cart) {
                wc_load_cart();
            }
            if ( ! function_exists('WC') || ! WC()->cart ) {
                wp_send_json_error( array('message' => __('Cart unavailable.', 'cart-tools-for-woocommerce')), 503 );
            }
            $product_id   = caatc_post_integer('product_id', 1);
            $variation_id = caatc_post_integer('variation_id', 0, '0');
            $quantity_raw = caatc_post_token('quantity', '1');
            if (false === $product_id || false === $variation_id) {
                wp_send_json_error(array('message' => __('Invalid product selection.', 'cart-tools-for-woocommerce')), 400);
            }
            if (!is_numeric($quantity_raw) || !is_finite((float)$quantity_raw) || (float)$quantity_raw <= 0) {
                wp_send_json_error(array('message' => __( 'Enter a valid quantity.', 'cart-tools-for-woocommerce' )), 400);
            }
            $quantity = wc_stock_amount($quantity_raw);
            if ((float)$quantity !== (float)$quantity_raw) {
                wp_send_json_error(array('message' => __( 'This quantity is unavailable for the item.', 'cart-tools-for-woocommerce' )), 400);
            }
            $variation = array();
            // This request needs both objects. Let Woo build and validate each normally
            // after WordPress has primed their posts, taxonomy links and metadata together.
            if ($product_id && $variation_id && $variation_id !== $product_id) {
                _prime_post_caches(array($product_id, $variation_id), true, true);
            }
            $product = $product_id ? wc_get_product($product_id) : false;
            if ( ! $product || 'publish' !== $product->get_status() || post_password_required($product_id) || ! $product->is_purchasable() ) {
                wp_send_json_error( array('message' => __('Product or quantity unavailable.', 'cart-tools-for-woocommerce')), 400 );
            }
            if ( ! $product->is_type(array('simple','variable')) ) {
                wp_send_json_error( array('message' => __('This product type requires its original add-to-cart flow.', 'cart-tools-for-woocommerce')), 400 );
            }
            if ( $product->is_type('variable') ) {
                foreach ($product->get_attributes() as $attribute) {
                    if (!$attribute->get_variation()) continue;
                    $name = wc_variation_attribute_name($attribute->get_name());
                    if (!isset($_POST['variation'][$name]) || !is_string($_POST['variation'][$name])) continue;
                    $value = $attribute->is_taxonomy()
                        ? sanitize_title(wp_unslash($_POST['variation'][$name]))
                        : sanitize_text_field(wp_unslash($_POST['variation'][$name]));
                    if ('' !== $value || empty($statistics_options['enable_minimize_cart_data'])) {
                        $variation[$name] = $value;
                    }
                }
                $chosen = $variation_id ? wc_get_product($variation_id) : false;
                if ( ! $chosen || ! $chosen->is_type('variation') || $chosen->get_parent_id() !== $product_id || ! $chosen->variation_is_active() || ! $chosen->variation_is_visible() || ! $chosen->is_in_stock() || ! $chosen->is_purchasable() ) {
                    wp_send_json_error( array('message' => __('Choose an available variation.', 'cart-tools-for-woocommerce')), 400 );
                }
            } elseif ($variation_id) {
                wp_send_json_error( array('message' => __('Invalid product variation.', 'cart-tools-for-woocommerce')), 400 );
            }
            $effective_product = $variation_id ? $chosen : $product;
            $minimum = $effective_product->get_min_purchase_quantity();
            $step = method_exists($effective_product, 'get_purchase_quantity_step') ? $effective_product->get_purchase_quantity_step() : null;
            if (is_numeric($step) && (float)$step > 0) {
                $increments = ($quantity - $minimum) / (float)$step;
                if (abs(round($increments) - $increments) > 0.000001) {
                    wp_send_json_error(array('message' => __( 'Choose one of the quantities offered.', 'cart-tools-for-woocommerce' )), 400);
                }
            }
            $maximum = $effective_product->get_max_purchase_quantity();
            if (!$effective_product->is_in_stock() || $quantity < $minimum || ($maximum >= 0 && $quantity > $maximum)) {
                wp_send_json_error(array('message' => __('The requested quantity is unavailable.', 'cart-tools-for-woocommerce')), 400);
            }
            // Match the validation hook used by WooCommerce's native AJAX handler.
            // Cart::add_to_cart additionally validates stock, variations and quantities.
            $previous_notices = wc_get_notices();
            $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation);
            if (!$passed_validation) {
                $errors = wc_get_notices('error');
                $message = count($errors) > count($previous_notices['error'] ?? array()) ? wp_strip_all_tags(end($errors)['notice']) : __('The product could not be added to the cart.', 'cart-tools-for-woocommerce');
                wc_set_notices($previous_notices);
                wp_send_json_error(array('message' => $message), 400);
            }
            $add_started = microtime(true);
            $added = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation);
            if ( ! $added ) {
                $notices = wc_get_notices('error');
                $message = count($notices) > count($previous_notices['error'] ?? array()) ? wp_strip_all_tags(end($notices)['notice']) : __('The product could not be added to the cart.', 'cart-tools-for-woocommerce');
                wc_set_notices($previous_notices);
                wp_send_json_error( array('message' => $message), 400 );
            }
            // Match native WooCommerce AJAX success hook so extensions can react.
            do_action('woocommerce_ajax_added_to_cart', $product_id);
            $add_duration = microtime(true) - $add_started;
            // WC_Cart::add_to_cart() führt bereits die benötigten Hooks aus.
            // Weitere Totals-Berechnungen oder zweite Statistik-AJAX-Anfragen vermeiden.
            if ($statistics_mode !== 'off') $this->queue_statistic('button_add_to_cart');
            $popup_requested = caatc_post_token('popup_shown') === '1';
            // Resolve redirects after the successful mutation, in the actual product context.
            // Payment and theme plugins can register this filter even when most products stay put.
            $redirect = apply_filters( 'woocommerce_add_to_cart_redirect', false, $product );
            if ( ! $redirect && 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) $redirect = wc_get_cart_url();
            $redirect = is_string( $redirect ) && $redirect !== '' ? wp_validate_redirect( $redirect, wc_get_cart_url() ) : '';
            $popup_shown = $popup_requested && ! $redirect && !empty($statistics_options['enable_popup']);
            $proposed = caatc_post_token('popup_variant');
            $popup_started = microtime(true);
            $popup_variant = $popup_shown ? caatc_record_popup_cart(!empty($statistics_options['test_popup_layout']), $proposed, $statistics_options) : '';
            $popup_duration = microtime(true) - $popup_started;
            $line = WC()->cart->get_cart_item($added);
            $sold_product = $line['data'] ?? $effective_product;
            $fragments_started = microtime(true);
            $fragments = caatc_build_cart_fragments(caatc_get_options()['fragment_mode'], caatc_post_token('fragment_mode'));
            $fragments_duration = microtime(true) - $fragments_started;
            $side_cart = caatc_post_token('want_side_cart') === '1' && caatc_side_cart_enabled() ? caatc_side_cart_snapshot(WC()->cart) : null;
            $response = array(
                'fragments' => $fragments,
                'cart_hash' => $side_cart['cart_hash'] ?? WC()->cart->get_cart_hash(),
                'cart_count' => $side_cart['count'] ?? WC()->cart->get_cart_contents_count(),
                'side_cart' => $side_cart,
                'redirect_url' => $redirect,
                'popup_variant' => $popup_variant,
                'recommendation_token' => $popup_shown && !empty(caatc_get_options()['enable_recommendations'])
                    ? wp_create_nonce('caatc_popup_recs_' . $product_id) : '',
            );
            $popup_started = microtime(true);
            $response['popup_summary'] = $popup_shown && $popup_variant !== 'previous' ? caatc_popup_cart_summary(WC()->cart) : null;
            $popup_duration += microtime(true) - $popup_started;
            // Our confirmation uses the authoritative popup summary. Older clients
            // and callers that request the full response also receive its separate HTML subtotal.
            $response_mode = caatc_post_token('response_mode');
            $confirmation = in_array($response_mode, array('confirmation', 'confirmation_tracking'), true);
            $tracking = 'confirmation_tracking' === $response_mode && (
                ( ! empty( $statistics_options['ga4_opt_in'] ) && caatc_visitor_has_consent( 'statistics', 'google-analytics' ) ) ||
                ( ! empty( $statistics_options['meta_opt_in'] ) && caatc_visitor_has_consent( 'marketing', 'facebook-pixel' ) )
            );
            $response['quantity'] = $quantity;
            if (!$confirmation) {
                $response['cart_subtotal'] = WC()->cart->get_cart_subtotal();
            }
            if (!$confirmation || $tracking) {
                $response['currency'] = get_woocommerce_currency();
                $response['item_id'] = $variation_id ?: $product_id;
                $response['unit_price'] = wc_get_price_to_display($sold_product);
            }
            if (!$confirmation || $popup_requested || $tracking) {
                $response['product_name'] = $sold_product->get_name();
            }
            if (!$confirmation || $popup_requested) {
                $image_id = $sold_product->get_image_id();
                $response['product_image_url'] = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
            }
            // Append our timings so other plugins and the web server can supply their own metrics.
            if (!headers_sent()) {
                $timing = sprintf(
                    'Server-Timing: caatc-handler;dur=%.2F, caatc-add;dur=%.2F, caatc-fragments;dur=%.2F, caatc-popup;dur=%.2F',
                    (microtime(true) - $handler_started) * 1000, $add_duration * 1000,
                    $fragments_duration * 1000, $popup_duration * 1000
                );
                if (isset($_SERVER['REQUEST_TIME_FLOAT'])) {
                    $timing .= sprintf(', caatc-before-handler;dur=%.2F', max(0, $handler_started - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000);
                }
                header($timing, false);
            }
            // These are standalone JSON responses. Keep the original values of
            // all fragment strings without expanding URLs and non-ASCII text.
            wp_send_json_success($response, null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        // Standardausgaben für Sale-Badge, Produktmeta, Empfehlungen, Listenbewertung und Cross-Sells ausblenden
        public function optimize_woocommerce_hooks() {
            $options = caatc_get_options();
            if ( ! empty($options['enable_remove_hooks']) ) {

                remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );
                remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
                remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
                remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_rating', 5 );
                remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
                // Checkout-Buttons niemals durch eine Performance-Option entfernen.
            }
        }

        // Produktobjekte nur innerhalb derselben Anfrage wiederverwenden.
        public function get_cached_product( $product_id ) {
            static $request_cache = array();
            $product_id = absint($product_id);
            if (!$product_id) return false;
            if (!array_key_exists($product_id, $request_cache)) {
                $request_cache[$product_id] = wc_get_product($product_id);
            }
            return $request_cache[$product_id];
        }

        // Warenkorb-Optimierungen
        public function conditional_cart_optimizations() {
            $options = caatc_get_options();

            $enable_dequeue_non_shop      = ! empty($options['enable_dequeue_non_shop']);
            $enable_reduce_heartbeat      = ! empty($options['enable_reduce_heartbeat']);
            $enable_lazy_load_cart_images = ! empty($options['enable_lazy_load_cart_images']);
            $enable_session_optimization  = ! empty($options['enable_session_optimization']);
            $enable_hide_minicart_on_cart = ! empty($options['enable_hide_minicart_on_cart']);
            $enable_dns_prefetch          = ! empty($options['enable_dns_prefetch']);
            $enable_checkout_preload      = ! empty($options['enable_checkout_preload']);
            $enable_critical_css          = ! empty($options['enable_critical_css']);

            if ($enable_dequeue_non_shop) {
                add_action('wp_enqueue_scripts', function() {
                    if (is_admin() || is_woocommerce() || is_cart() || is_checkout() || is_account_page()) return;
                    global $post;
                    if ($post && (has_shortcode($post->post_content, 'product_page') || has_shortcode($post->post_content, 'add_to_cart') || has_shortcode($post->post_content, 'products') || has_shortcode($post->post_content, 'product') || has_shortcode($post->post_content, 'woocommerce_cart') || strpos($post->post_content, '<!-- wp:woocommerce/') !== false)) return;
                    foreach (array('wc-single-product', 'wc-add-to-cart-variation', 'wc-checkout', 'wc-cart') as $handle) {
                        wp_dequeue_script($handle);
                    }
                }, 100);
            }

            if ( $enable_reduce_heartbeat ) {
                add_filter( 'heartbeat_settings', function( $settings ) {
                    if ( is_cart() || is_checkout() ) {
                        $settings['interval'] = 60;
                    }
                    return $settings;
                });
            }

            if ( $enable_lazy_load_cart_images ) {
                add_filter( 'woocommerce_product_get_image', function( $image, $product ) {
                    if (!function_exists('is_cart') || !is_cart()) return $image;
                    return preg_replace('/<img(?![^>]*loading=)/', '<img loading="lazy" ', $image, 1);
                }, 10, 2 );
            }

            if ( $enable_session_optimization ) {
                add_filter('wc_session_expiration', function($expiration) { return min((int) $expiration, DAY_IN_SECONDS); });
                add_filter('wc_session_expiring', function($expiring) { return min((int) $expiring, 23 * HOUR_IN_SECONDS); });
            }

            if ( $enable_hide_minicart_on_cart ) {
                add_action( 'wp_enqueue_scripts', static function () {
                    if ( ! is_cart() ) {
                        return;
                    }

                    add_filter( 'woocommerce_widget_cart_is_hidden', '__return_true' );
                    wp_enqueue_style( 'caatc-cart-minicart', plugins_url( 'css/cart-minicart.css', CAATC_PLUGIN_FILE ), array(), CAATC_VERSION );
                }, 99 );
            }

            if ( $enable_dns_prefetch ) {
                add_filter('wp_resource_hints', function ($urls, $type) {
                    return $type === 'dns-prefetch' && (is_product() || is_cart())
                        ? caatc_payment_resource_hints($urls, $type) : $urls;
                }, 10, 2);
            }

            if ( $enable_checkout_preload ) {
                add_filter( 'wp_resource_hints', static function ( $urls, $type ) {
                    if ( 'prefetch' === $type && is_cart() ) {
                        $urls[] = wc_get_checkout_url();
                    }
                    return $urls;
                }, 10, 2 );
            }

            if ( $enable_critical_css ) {
                add_action( 'wp_enqueue_scripts', static function () use ( $options ) {
                    if ( ! is_product() || empty( $options['enable_popup'] ) ) {
                        return;
                    }

                    // Queue the initial layout before the full popup stylesheet.
                    wp_register_style( 'caatc-popup-critical', false, array(), CAATC_VERSION );
                    wp_enqueue_style( 'caatc-popup-critical' );
                    wp_add_inline_style( 'caatc-popup-critical', '#custom_savings_popup{position:fixed;inset:0;z-index:999999;display:none}#custom_savings_popup .custom_popup-content{max-height:90vh;overflow:auto}' );
                }, 1 );
            }

            // Der eigene Frontend-Code wird bei aktivierter Option mit defer geladen.
            // WooCommerce- und Payment-Abhängigkeiten behalten ihre originale Reihenfolge.
        }

        // Checkout-Optimierungen
        public function conditional_checkout_optimizations() {
            $options = caatc_get_options();

            $enable_remove_checkout_scripts  = ! empty($options['enable_remove_checkout_scripts']);
            $enable_optimize_checkout_fields = ! empty($options['enable_optimize_checkout_fields']);
            $enable_checkout_dns_prefetch    = ! empty($options['enable_checkout_dns_prefetch']);
            $enable_checkout_async_payments  = ! empty($options['enable_checkout_async_payments']);
            $remove_cross_sells_at_checkout  = ! empty($options['remove_cross_sells_at_checkout']);
            $remove_shipping_calculator      = ! empty($options['remove_shipping_calculator']);
            $remove_coupon_field             = ! empty($options['remove_coupon_field']);
            $reduce_ajax_recalc              = ! empty($options['reduce_ajax_recalc']);

            if ( $enable_remove_checkout_scripts ) {
                add_action( 'wp_enqueue_scripts', function() {
                    global $post;
                    if ( is_checkout() && ! caatc_is_block_checkout() && ! is_order_received_page() && $post && !has_shortcode($post->post_content, 'contact-form-7') && !has_block('contact-form-7/contact-form-selector', $post) ) {
                        wp_dequeue_script('contact-form-7');
                        wp_dequeue_style('contact-form-7');
                    }
                }, 99 );
            }

            if ( $enable_optimize_checkout_fields && ! caatc_is_block_checkout() ) {
                add_filter('woocommerce_checkout_fields', function($fields) {
                    if ( empty($fields['billing']['billing_company']['required']) ) {
                        unset($fields['billing']['billing_company']);
                    }
                    if ( empty($fields['billing']['billing_phone']['required']) ) {
                        unset($fields['billing']['billing_phone']);
                    }
                    if ( empty($fields['order']['order_comments']['required']) ) {
                        unset($fields['order']['order_comments']);
                    }
                    return $fields;
                });
            }

            if ( $enable_checkout_dns_prefetch ) {
                add_filter('wp_resource_hints', function ($urls, $type) {
                    return $type === 'dns-prefetch' && is_checkout() && !is_order_received_page()
                        ? caatc_payment_resource_hints($urls, $type) : $urls;
                }, 10, 2);
            }

            if ($enable_checkout_async_payments) {
                add_filter('wp_resource_hints', function ($urls, $type) {
                    return $type === 'preconnect' && is_checkout() && !is_order_received_page()
                        ? caatc_payment_resource_hints($urls, $type) : $urls;
                }, 10, 2);
            }

            if ($remove_cross_sells_at_checkout) {
                add_action('wp', function () {
                    if (is_cart()) remove_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display');
                });
                // Filter the native cart's IDs before Store API loads/formats their products.
                // This also covers internal REST dispatch, batch children and cart/extensions.
                // is_cart() is a page-query check and cannot identify these API requests.
                // Product-level cross-sell IDs (used by popup and third-party recommendations) stay intact.
                add_filter('woocommerce_cart_crosssell_ids', '__return_empty_array', PHP_INT_MAX);
            }

            if ($remove_shipping_calculator) {
                add_filter('pre_option_woocommerce_enable_shipping_calc', static function ($value) { return is_cart() && !caatc_is_block_cart() ? 'no' : $value; });
            }

            if ( $remove_coupon_field ) {
                add_action('wp', static function () {
                    if (is_checkout() && !caatc_is_block_checkout()) {
                        remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10);
                    }
                });
                add_filter('render_block_woocommerce/checkout-order-summary-coupon-form-block', '__return_empty_string');
            }

            if ($reduce_ajax_recalc) {
                add_action('wp_enqueue_scripts', function () {
                    if (!is_checkout() || is_order_received_page()) return;
                    if (caatc_is_block_checkout()) return;
                    wp_enqueue_script('caatc-checkout', plugins_url('js/checkout.js', CAATC_PLUGIN_FILE), array('wc-checkout'), CAATC_STATIC_ASSET_VERSION, true);
                }, 100);
            }
        }

        // Native WC_Session_Handler already caches session reads in the WC session
        // cache group and persists to the database. Do not replace it or its cookies.
        public function init_memory_store_integration() {
            $options = caatc_get_options();
            if (empty($options['enable_memory_store_sessions']) || !wp_using_ext_object_cache()) return;
            add_action('woocommerce_load_cart_from_session', static function () {
                if (!WC()->session) return;
                $items = WC()->session->get('cart', array());
                $ids = array();
                foreach ((array) $items as $item) {
                    if (!empty($item['product_id'])) $ids[] = absint($item['product_id']);
                    if (!empty($item['variation_id'])) $ids[] = absint($item['variation_id']);
                }
                if ($ids) _prime_post_caches(array_unique($ids), true, true);
            });
        }

        private function stats_table() {
            global $wpdb;
            return $wpdb->prefix . 'caatc_statistics';
        }

        public function get_statistics($days = 0) {
            global $wpdb;
            $types = array('add_attempts','button_add_to_cart','button_view_cart','button_checkout','button_continue_shopping','recommendation_clicks');
            $result = array_fill_keys($types, 0);
            $table = $this->stats_table();
            if ($days) {
                $today = current_datetime();
                $first = $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
                // Read one fresh report for the admin view; cart updates can arrive concurrently.
                $rows = $wpdb->get_results($wpdb->prepare("SELECT SUBSTRING(stat_type, 12) AS stat_type, SUM(total) AS total FROM %i WHERE stat_type BETWEEN %s AND %s GROUP BY SUBSTRING(stat_type, 12)", $table, $first . ':', $today->format('Y-m-d') . ':z'), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live aggregate of plugin-owned counters.
            } else {
                // All dated keys start with digits; lifetime keys start with the event name.
                $rows = $wpdb->get_results($wpdb->prepare("SELECT stat_type, total FROM %i WHERE stat_type BETWEEN %s AND %s", $table, min($types), max($types)), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live primary-key range on the plugin's counters.
            }
            if ( is_array($rows) ) {
                foreach ($rows as $row) {
                    if (isset($result[$row['stat_type']])) $result[$row['stat_type']] = absint($row['total']);
                }
            }
            return $result;
        }

        private function reset_statistics() {
            global $wpdb;
            // Clear both sets of counters together. Rotate the cohort marker only after a successful reset.
            if (false === $wpdb->query('START TRANSACTION')) return false; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The reset spans two plugin tables and one option.
            if (false === $wpdb->query($wpdb->prepare('DELETE FROM %i', $this->stats_table())) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Authorized transactional reset of the plugin's table.
                || false === $wpdb->query($wpdb->prepare('DELETE FROM %i', $wpdb->prefix . 'caatc_popup_carts'))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Both plugin tables are reset in the same transaction.
                $wpdb->query('ROLLBACK');
                return false;
            }
            $options = get_option('caatc_options', array());
            $options['statistics_reset_generation'] = wp_generate_uuid4();
            if (!update_option('caatc_options', $options) || false === $wpdb->query('COMMIT')) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Commit only after the cohort marker has been saved.
                $wpdb->query('ROLLBACK');
                wp_cache_delete('alloptions', 'options');
                wp_cache_delete('caatc_options', 'options');
                return false;
            }
            return true;
        }

        private function queue_statistic($type, $count = 1) {
            if ( ! caatc_visitor_has_consent( 'statistics' ) ) return;
            if (!$this->pending_statistics) {
                // Also count a validated request when WooCommerce exits early with an error.
                add_action('shutdown', array($this, 'flush_statistics'), 1);
            }
            $this->pending_statistics[$type] = ($this->pending_statistics[$type] ?? 0) + $count;
        }

        public function flush_statistics() {
            if (!$this->pending_statistics) return;
            global $wpdb;
            $day = current_datetime()->format('Y-m-d');
            $rows = array();
            // Always lock the counter keys in the same order across concurrent requests.
            ksort($this->pending_statistics, SORT_STRING);
            foreach ($this->pending_statistics as $type => $count) {
                $rows[] = $wpdb->prepare('(%s, %d), (%s, %d)', $type, $count, $day . ':' . $type, $count);
            }
            $this->pending_statistics = array();
            remove_action('shutdown', array($this, 'flush_statistics'), 1);
            // Each pair above has four literal placeholders and four bound values. Send the batch once.
            $insert = $wpdb->prepare('INSERT INTO %i (stat_type, total) VALUES ', $this->stats_table());
            $wpdb->query($insert . implode(', ', $rows) . ' ON DUPLICATE KEY UPDATE total = total + VALUES(total)'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Table and every tuple are separately prepared; increments must be atomic.
        }

        public function caatc_record_stats() {
            if (!caatc_is_post_request()) wp_send_json_error(array(), 405);
            check_ajax_referer('caatc_cart_action', 'nonce');
            if ((caatc_get_options()['local_statistics_mode'] ?? 'off') !== 'detailed') wp_send_json_success();
            $valid_types = array('button_view_cart','button_checkout','button_continue_shopping','recommendation_clicks');
            // Older cached pages submit one event. New clients send bounded, aggregated counts.
            $events = isset($_POST['events']) ? wp_unslash($_POST['events']) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict key allowlist and integer range checks below.
            if ($events === null && isset($_POST['stat_type']) && is_string($_POST['stat_type'])) {
                $events = array(caatc_post_token('stat_type') => 1);
            }
            if (!is_array($events) || !$events || count($events) > count($valid_types)) {
                wp_send_json_error(array('message' => __( 'Invalid statistics data.', 'cart-tools-for-woocommerce' )), 400);
            }
            foreach ($events as $type => $count) {
                if (!in_array($type, $valid_types, true) || !is_scalar($count) || !ctype_digit((string)$count) || (int)$count < 1 || (int)$count > 20) {
                    wp_send_json_error(array('message' => __( 'Invalid statistics data.', 'cart-tools-for-woocommerce' )), 400);
                }
            }
            foreach ($events as $type => $count) $this->queue_statistic($type, (int)$count);
            wp_send_json_success();
        }

    } // Ende Klasse CAATC_Cart_Tools

    new CAATC_Cart_Tools();
}

// Plugin starten
add_action( 'woocommerce_loaded', 'caatc_init_plugin' );

// PageView wird ausschließlich vom jeweiligen Analytics-/Pixel-Plugin ausgelöst,
// damit nicht bei jedem Seitenaufruf doppelte Ereignisse entstehen.

// Track checkout for both legacy and block checkouts. Avoid payment/checkout scripts changes.
add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('is_checkout') || !is_checkout() || is_order_received_page()) return;
    $options = caatc_get_options();
    if (empty($options['ga4_opt_in']) && empty($options['meta_opt_in'])) return;
    caatc_register_consent_script();
    wp_register_script('caatc-tracking', plugins_url('js/tracking.js', CAATC_PLUGIN_FILE), array( 'caatc-consent' ), CAATC_STATIC_ASSET_VERSION, true);
    wp_enqueue_script('caatc-tracking');
    wp_add_inline_script('caatc-tracking', 'window.caatcTracking = ' . wp_json_encode(array(
        'kind' => 'checkout',
        'cart_hash' => WC()->cart ? WC()->cart->get_cart_hash() : '',
        'ga4_opt_in' => !empty($options['ga4_opt_in']),
        'meta_opt_in' => !empty($options['meta_opt_in']),
        'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '',
    )) . ';', 'before');
}, 50);

function caatc_render_purchase_tracking($order_id) {
    static $rendered = array();
    if (isset($rendered[$order_id])) return;
    $options = caatc_get_options();
    if (empty($options['ga4_opt_in']) && empty($options['meta_opt_in'])) return;
    $order = $order_id ? wc_get_order($order_id) : false;
    if (!$order || !$order->get_id()) return;
    // Only disclose order data to the purchaser/key holder; do not track failed orders.
    // WooCommerce sends an order key in the confirmation URL. The exact secret is compared below.
    $key = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only purchaser verification.
    $owner = is_user_logged_in() && (int)$order->get_customer_id() === get_current_user_id();
    if (!$owner && (!$key || !hash_equals((string)$order->get_order_key(), (string)$key))) return;
    if (in_array($order->get_status(), array('failed','cancelled','refunded','trash','pending'), true)) return;
    if (!$order->is_paid() && !apply_filters('caatc_track_unpaid_order', false, $order)) return;
    $payload = array(
        'kind' => 'purchase',
        'ga4_opt_in' => !empty($options['ga4_opt_in']),
        'meta_opt_in' => !empty($options['meta_opt_in']),
        'order_id' => (string)$order->get_id(),
        'currency' => (string)$order->get_currency(),
        'value' => (float)$order->get_total(),
        'event_id' => 'caatc_purchase_' . $order->get_id(),
    );
    if ($payload['ga4_opt_in']) {
        $payload['ga_value'] = 0.0;
        $payload['items'] = array();
        foreach ($order->get_items('line_item') as $item) {
            $qty = (float)$item->get_quantity();
            $total = (float)$item->get_total();
            $payload['ga_value'] += $total;
            $payload['items'][] = array(
                'item_id' => (string)($item->get_variation_id() ?: $item->get_product_id()),
                'item_name' => $item->get_name(),
                'price' => $qty ? round($total / $qty, wc_get_price_decimals()) : 0,
                'quantity' => $qty,
            );
        }
        $payload['tax'] = (float)$order->get_total_tax();
        $payload['shipping'] = (float)$order->get_shipping_total();
        $payload['transaction_id'] = (string)$order->get_order_number();
    }
    $rendered[$order_id] = true;
    caatc_register_consent_script();
    wp_register_script('caatc-tracking', plugins_url('js/tracking.js', CAATC_PLUGIN_FILE), array( 'caatc-consent' ), CAATC_STATIC_ASSET_VERSION, true);
    wp_enqueue_script('caatc-tracking');
    wp_add_inline_script('caatc-tracking', 'window.caatcTracking = ' . wp_json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
}
add_action('woocommerce_before_thankyou', 'caatc_render_purchase_tracking', 10, 1);
add_action('woocommerce_thankyou', 'caatc_render_purchase_tracking', 10, 1);

