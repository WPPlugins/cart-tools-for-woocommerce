(function () {
    'use strict';
    var data = window.caatcTracking;
    if (!data || !data.kind || typeof window.caatcHasConsent !== 'function') return;

    var sent = { ga: !data.ga4_opt_in, meta: !data.meta_opt_in };
    var purchase = data.kind === 'purchase';
    var identifier = purchase ? data.order_id : data.cart_hash;
    var keyGA = 'caatc_ga_' + data.kind + '_' + identifier;
    var keyMeta = 'caatc_meta_' + data.kind + '_' + identifier;
    var timer;
    var attempts = 0;

    function stored(key) {
        try { return (purchase ? window.localStorage : window.sessionStorage).getItem(key) === '1'; }
        catch (error) { return false; }
    }
    function remember(key) {
        try { (purchase ? window.localStorage : window.sessionStorage).setItem(key, '1'); }
        catch (error) { /* Storage can be unavailable in a private window. */ }
    }

    function send() {
        window.clearTimeout(timer);
        if (!sent.ga && window.caatcHasConsent('statistics', 'google-analytics')) {
            sent.ga = stored(keyGA);
            if (!sent.ga && typeof window.gtag === 'function') {
                try {
                    if (purchase) {
                        window.gtag('event', 'purchase', {
                            transaction_id: data.transaction_id, currency: data.currency, value: data.ga_value,
                            tax: data.tax, shipping: data.shipping, items: data.items
                        });
                    } else {
                        window.gtag('event', 'begin_checkout', { currency: data.currency });
                    }
                    sent.ga = true;
                    remember(keyGA);
                } catch (error) { /* The shop's tag may still be loading. */ }
            }
        }
        if (!sent.meta && window.caatcHasConsent('marketing', 'facebook-pixel')) {
            sent.meta = stored(keyMeta);
            if (!sent.meta && typeof window.fbq === 'function') {
                try {
                    if (purchase) {
                        window.fbq('track', 'Purchase', { value: data.value, currency: data.currency }, { eventID: data.event_id });
                    } else {
                        window.fbq('track', 'InitiateCheckout');
                    }
                    sent.meta = true;
                    remember(keyMeta);
                } catch (error) { /* The shop's tag may still be loading. */ }
            }
        }
        if (sent.ga && sent.meta) {
            document.removeEventListener('wp_listen_for_consent_change', onConsentChange);
            document.removeEventListener('wp_consent_api_status_change_service', onConsentChange);
        } else if (++attempts < 16) {
            timer = window.setTimeout(send, 500);
        }
    }

    function onConsentChange() {
        attempts = 0;
        window.clearTimeout(timer);
        timer = window.setTimeout(send, 0);
    }

    document.addEventListener('wp_listen_for_consent_change', onConsentChange);
    document.addEventListener('wp_consent_api_status_change_service', onConsentChange);
    send();
}());
