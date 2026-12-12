(function () {
    'use strict';

    window.caatcHasConsent = function (category, service) {
        if (typeof window.wp_has_consent !== 'function') return false;

        try {
            // The Consent API may allow an unset choice when a site uses opt-out.
            var prefix = (window.consent_api && window.consent_api.cookie_prefix) || 'wp_consent';
            var grant = prefix + '_' + category + '=allow';
            var allowed = document.cookie.split(';').some(function (cookie) {
                return cookie.trim() === grant;
            });
            if (!allowed || window.wp_has_consent(category) !== true) return false;
            return !service || typeof window.wp_is_service_denied !== 'function' || !window.wp_is_service_denied(service);
        } catch (error) {
            return false;
        }
    };
}());
