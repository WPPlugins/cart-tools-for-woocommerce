<?php
defined('ABSPATH') || exit;

/** Build a fresh image tag. Gateway-supplied markup never becomes interactive in the cart. */
function caatc_payment_logo_image($url, $label) {
    if (!is_string($url) || trim($url) === '') {
        return '';
    }

    $url = trim($url);
    // Some gateway bundles expose their logos as image data instead of a file URL.
    if (preg_match('~^data:image/(?:png|gif|jpeg|webp|avif|svg\+xml);base64,[A-Za-z0-9+/=\r\n]+$~Di', $url)) {
        $src = esc_attr($url);
    } elseif (preg_match('~^(?:https?://|/)~i', $url)) {
        $src = esc_url($url, array('https', 'http'));
    } else {
        return '';
    }

    return $src === '' ? '' : '<img src="' . $src . '" alt="' . esc_attr($label) . '" decoding="async">';
}

/** Preserve provider-supplied logos and card brands without making up wallet or card availability. */
function caatc_gateway_logo_html($gateway, $label) {
    $markup = (string) $gateway->get_icon();
    $images = array();
    if ($markup !== '' && class_exists('WP_HTML_Tag_Processor')) {
        $tags = new WP_HTML_Tag_Processor($markup);
        while ($tags->next_tag('IMG')) {
            $alt = $tags->get_attribute('alt');
            $image = caatc_payment_logo_image($tags->get_attribute('src'), is_string($alt) && trim($alt) !== '' ? $alt : $label);
            if ($image !== '') {
                $images[$image] = $image;
            }
        }
    }
    if ($images) {
        return implode('', $images);
    }

    // WooPayments also exposes the payment method's own image URL for the block checkout.
    if (is_callable(array($gateway, 'get_icon_url'))) {
        $image = caatc_payment_logo_image($gateway->get_icon_url(), $label);
        if ($image !== '') {
            return $image;
        }
    }

    if (stripos($markup, '<svg') !== false && preg_match_all('~<svg\b[^>]*>.*?</svg\s*>~is', $markup, $matches)) {
        foreach ($matches[0] as $svg) {
            if (!preg_match('~^<svg\b[^>]*\sxmlns\s*=~i', $svg)) {
                $svg = preg_replace('~^<svg\b~i', '<svg xmlns="http://www.w3.org/2000/svg"', $svg, 1);
            }
            // Keep inline SVG in an image context: no scripts, links or IDs in the shop document.
            $images[] = caatc_payment_logo_image('data:image/svg+xml;base64,' . base64_encode($svg), $label);
        }
        return implode('', $images);
    }
    return caatc_payment_logo_image($gateway->icon ?? '', $label);
}

/** Offline and custom gateways frequently have a checkout title but no logo. */
function caatc_payment_fallback_html($id, $label) {
    $paths = array(
        'bacs'   => '<path d="M3 9l9-6 9 6H3zm2 11h14M6 17v-6m6 6v-6m6 6v-6"/>',
        'cod'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M5 9h1m12 6h1"/>',
        'cheque' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M5 10h8m-8 4h4m4 0 1-1 2 1 3-2"/>',
    );
    $path = $paths[$id] ?? '<path d="M19 7V5a1 1 0 0 0-1-1H6a3 3 0 0 0 0 6h14v10H6a3 3 0 0 1-3-3V7m17 6h-5v4h5"/>';
    return '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">'
        . $path . '</svg><span>' . esc_html($label) . '</span>';
}

/** Resolve availability only inside the customer's current WooCommerce cart request. */
function caatc_render_available_payment_icons() {
    $woo = function_exists('WC') ? WC() : null;
    if (!$woo || !$woo->session || !$woo->cart || $woo->cart->is_empty()) {
        return '';
    }
    try {
        if (!$woo->cart->needs_payment()) {
            return '';
        }
        $gateways = $woo->payment_gateways()->get_available_payment_gateways();
    } catch (Throwable $error) {
        // A checkout-only extension may expect data that isn't available in a cart request.
        return '';
    }
    return caatc_render_payment_icon_list($gateways);
}

/** Share the badge markup across cart confirmations, product pages and settings previews. */
function caatc_render_payment_icon_list($gateways, $note = '', $show_heading = true) {
    $items = '';
    foreach ($gateways as $gateway) {
        $id = (string) $gateway->id;
        try {
            $label = caatc_side_cart_text($gateway->get_title());
            if ($label === '') {
                $label = caatc_side_cart_text($gateway->get_method_title());
            }
        } catch (Throwable $error) {
            $label = '';
        }
        if ($label === '') {
            continue;
        }
        try {
            $logo = caatc_gateway_logo_html($gateway, $label);
        } catch (Throwable $error) {
            $logo = '';
        }
        $items .= '<li class="caatc-payment-icons__item" title="' . esc_attr($label) . '">'
            . ($logo !== '' ? $logo : caatc_payment_fallback_html($id, $label)) . '</li>';
    }

    if ($items === '') {
        return '';
    }
    $heading = __('Payment methods', 'cart-tools-for-woocommerce');
    return '<div class="caatc-payment-icons">'
        . ($show_heading ? '<span class="caatc-payment-icons__label" aria-hidden="true">' . esc_html($heading) . '</span>' : '')
        . '<ul class="caatc-payment-icons__list" role="list" aria-label="' . esc_attr($heading) . '">'
        . $items . '</ul>'
        . ($note === '' ? '' : '<span class="caatc-payment-icons__note">' . esc_html($note) . '</span>')
        . '</div>';
}
