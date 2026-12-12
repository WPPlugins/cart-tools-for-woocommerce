(function () {
    'use strict';

    function initialize() {
        const host = document.querySelector('.caatc-product-payments[data-product-id][data-endpoint]');
        if (!host) return;

        const id = host.dataset.productId;
        const forms = 'form.cart, form.wc-block-add-to-cart-with-options, form.wp-block-woocommerce-add-to-cart-with-options';
        function matchesProduct(form) {
            if (!form || !form.matches(forms)) return false;
            const field = form.querySelector('[name="product_id"], [name="add-to-cart"]');
            const productId = form.dataset.product_id || (field && field.value);
            return !productId || productId === id;
        }
        const previous = host.previousElementSibling;
        const candidates = [host.closest(forms), previous];
        if (previous) candidates.push(...previous.querySelectorAll(forms));
        const scope = host.closest('.summary, .product, .wp-block-woocommerce-single-product') || host.parentElement;
        if (scope) candidates.push(...scope.querySelectorAll(forms));
        const form = candidates.find(matchesProduct);
        if (!form) return;

        let visible = false;
        let selection;
        let timer;
        let request;
        let revision = 0;

        function selectedVariation() {
            const field = form.querySelector('input[name="variation_id"]');
            if (!field) return '';
            const value = field.value;
            if (/^[1-9]\d*$/.test(value)) return value;
            // A fully specified but unresolved selection may still be loading or be unavailable.
            const attributes = form.querySelectorAll('select[name^="attribute_"], input[type="hidden"][name^="attribute_"]');
            return attributes.length && Array.from(attributes).every(input => input.value !== '') ? null : '';
        }

        function update(force) {
            if (!visible) return;
            const variation = selectedVariation();
            if (!force && selection === variation) return;
            selection = variation;
            const current = ++revision;
            clearTimeout(timer);
            if (request) request.abort();
            host.hidden = true;
            host.replaceChildren();
            if (variation === null) return;

            // Coalesce the select change, Woo's resolved variation and cart-update events.
            timer = setTimeout(async function () {
                const controller = new AbortController();
                request = controller;
                const data = new URLSearchParams({product_id:id});
                if (variation) data.set('variation_id', variation);
                try {
                    const response = await fetch(host.dataset.endpoint, {
                        method:'POST', credentials:'same-origin', cache:'no-store', body:data, signal:controller.signal
                    });
                    if (!response.ok) return;
                    const result = await response.json();
                    if (current !== revision || !host.isConnected || !result.success || !result.data ||
                        typeof result.data.html !== 'string' || !result.data.html) return;
                    host.innerHTML = result.data.html;
                    host.hidden = false;
                } catch (error) {
                    // The optional preview has no effect on the add-to-cart form.
                } finally {
                    if (request === controller) request = null;
                }
            }, 100);
        }

        const variationField = form.querySelector('input[name="variation_id"]');
        if (variationField) {
            // The block's Interactivity API writes this hidden value without dispatching a change event.
            new MutationObserver(() => update(false)).observe(variationField, {attributes:true, attributeFilter:['value']});
            form.addEventListener('change', () => update(false));
            if (window.jQuery) {
                window.jQuery(form).on('found_variation.caatcProductPayments reset_data.caatcProductPayments change.caatcProductPayments', () => update(false));
            }
        }
        const refresh = () => update(true);
        document.addEventListener('caatc:cart-added', refresh);
        document.body.addEventListener('wc-blocks_added_to_cart', refresh);
        document.body.addEventListener('wc-blocks_removed_from_cart', refresh);
        if (window.jQuery) {
            window.jQuery(document.body).on('added_to_cart.caatcProductPayments removed_from_cart.caatcProductPayments', refresh);
        }
        window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });

        function start() {
            visible = true;
            update(true);
        }
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting)) {
                    observer.disconnect();
                    start();
                }
            }, {rootMargin:'280px'});
            observer.observe(form);
        } else {
            start();
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true});
    else initialize();
}());
