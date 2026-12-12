<?php
/** Applies a saved component design to the existing WooCommerce controls. */
defined('ABSPATH') || exit;

/** Pick the higher-contrast of black and white on an opaque sRGB colour. */
function caatc_designer_contrast_text($hex) {
    $channels = array_map(static function ($component) {
        $value = hexdec($component) / 255;
        return $value <= 0.04045 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
    }, str_split(substr($hex, 1), 2));
    $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    return $luminance > 0.179 ? '#000000' : '#ffffff';
}

/** Only complete, typed designs produce CSS. No merchant-entered CSS is interpolated. */
function caatc_designer_storefront_css($component, $options) {
    if (empty($options['designer_' . $component])) return '';
    $values = caatc_designer_clean_values($component, $options['designer_' . $component]);
    if (false === $values) return '';
    $radius = $values['radius'] . 'px';
    $background = $values['background'];
    $text = $values['text'];

    if ($component === 'button') {
        $sizes = array(
            'small'  => array(36, 14, 6, 14),
            'medium' => array(44, 16, 10, 18),
            'large'  => array(52, 18, 13, 24),
        );
        list($height, $font, $vertical, $horizontal) = $sizes[$values['size']];
        $hover = $values['hover'];
        // Cover classic Woo, verified loop links, and the real interactive product button.
        // Leave checkout/payment controls and product links (e.g. "choose options") alone.
        $button = 'body.caatc-button-designer :is(
            form .single_add_to_cart_button,
            form button[name="add-to-cart"], form input[type="submit"][name="add-to-cart"],
            a[data-caatc-simple], button[data-caatc-simple],
            .product_type_simple.add_to_cart_button,
            .wc-block-components-product-button button.add_to_cart_button,
            .wc-block-components-product-button button[data-product_id]
        ):not([hidden]):not([data-caatc-native]):not([data-caatc-native] *)';
        return "{$button} {
    box-sizing: border-box;
    background: {$background} !important;
    color: {$text} !important;
    border: 1px solid transparent !important;
    border-radius: {$radius} !important;
    min-height: {$height}px !important;
    padding: {$vertical}px {$horizontal}px !important;
    font-family: inherit;
    font-size: {$font}px !important;
    font-weight: 600;
    line-height: 1.25;
    text-align: center;
    text-decoration: none;
    white-space: normal;
    max-width: 100%;
}
{$button}:hover:not(:disabled):not(.disabled):not([aria-disabled=\"true\"]) {
    background: {$hover} !important;
    color: {$text} !important;
}
{$button}:focus-visible {
    outline: 2px solid currentColor !important;
    outline-offset: -4px;
}
{$button}:is(:disabled,.disabled,[aria-disabled=\"true\"]) { opacity: .62; cursor: not-allowed; }
{$button}.custom_loading { padding-inline-end: max(2rem, {$horizontal}px) !important; }";
    }

    $width = $values['width'] . 'px';
    $accent = $values['accent'];
    $on_accent = caatc_designer_contrast_text($accent);

    if ($component === 'popup') {
        $css = "#custom_savings_popup.caatc-neutral { --caatc-popup-width: {$width}; }
#custom_savings_popup.caatc-neutral .custom_popup-content {
    width: 100%;
    max-width: var(--caatc-popup-width);
    border-radius: {$radius};
    background: {$background};
    color: {$text};
}
#custom_savings_popup.caatc-neutral .caatc-header,
#custom_savings_popup.caatc-neutral .caatc-heading,
#custom_savings_popup.caatc-neutral #custom_close_popup { color: {$text}; }
#custom_savings_popup.caatc-enhanced.caatc-neutral .caatc-header {
    background: {$background};
    color: {$text};
    border-bottom-color: {$text}33;
}
#custom_savings_popup.caatc-neutral .custom_popup-buttons .custom_button { border-radius: {$radius}; }
#custom_savings_popup.caatc-neutral .custom_popup-buttons .button_checkout {
    background: {$accent};
    color: {$on_accent};
    border: 1px solid transparent;
}
#custom_savings_popup.caatc-neutral .custom_popup-buttons :is(.button_view_cart,.button_continue_shopping) {
    background: transparent;
    color: {$text};
}
#custom_savings_popup.caatc-neutral:not(.caatc-enhanced) .custom_popup-buttons :is(.button_view_cart,.button_continue_shopping) {
    border: 1px solid {$text}66;
}
#custom_savings_popup.caatc-neutral .button_checkout[href]:hover { filter: brightness(.94); }";
        // A separately configured recommendation panel retains its own colour scheme.
        if (empty($options['recommendation_bg_color']) || $options['recommendation_bg_color'] === 'transparent') {
            $css .= "\n#custom_savings_popup.caatc-neutral .recommended-products :is(h3,.rec-title) { color: {$text}; }";
        }
        return $css;
    }

    $scheme = caatc_designer_contrast_text($background) === '#000000' ? 'light' : 'dark';
    return "button.caatc-sc-launcher.caatc-neutral, #caatc-side-cart.caatc-neutral {
    --caatc-sc-navy: {$accent};
    --caatc-sc-ink: {$text};
    --caatc-sc-muted: {$text};
    --caatc-sc-sand: {$background};
    --caatc-sc-sand: color-mix(in srgb, {$text} 5%, {$background});
    --caatc-sc-gold: {$background};
    --caatc-sc-gold: color-mix(in srgb, {$text} 12%, {$background});
    --caatc-sc-line: {$text}33;
}
#caatc-side-cart.caatc-neutral {
    width: min(100%, {$width});
    border-radius: {$radius} 0 0 {$radius};
    background: {$background};
    color: {$text};
    color-scheme: {$scheme};
}
#caatc-side-cart.caatc-neutral .caatc-sc-head { background: {$background}; color: {$text}; }
#caatc-side-cart.caatc-neutral :is(.caatc-sc-qty,.caatc-sc-step,.caatc-sc-remove,.caatc-sc-close) {
    border-radius: {$radius};
    color: {$text};
}
#caatc-side-cart.caatc-neutral .caatc-sc-gift-link { color: {$text}; }
button.caatc-sc-launcher.caatc-neutral,
#caatc-side-cart.caatc-neutral :is(.caatc-sc-checkout,.caatc-sc-shop) {
    border-color: {$accent};
    border-radius: {$radius};
    background: {$accent};
    color: {$on_accent};
}
button.caatc-sc-launcher.caatc-neutral :is(.caatc-sc-launcher-label,svg) { color: inherit; }
button.caatc-sc-launcher.caatc-neutral .caatc-sc-badge { background: {$on_accent}; color: {$accent}; }
button.caatc-sc-launcher.caatc-neutral:is(:hover,:focus-visible),
#caatc-side-cart.caatc-neutral :is(.caatc-sc-checkout,.caatc-sc-shop):hover {
    background: {$accent};
    color: {$on_accent};
    filter: brightness(.94);
}
#caatc-side-cart.caatc-neutral :is(button,a,input):focus-visible,
button.caatc-sc-launcher.caatc-neutral:focus-visible { outline-color: currentColor; }";
}
