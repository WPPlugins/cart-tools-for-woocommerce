/* Use the shared purchase flow only for unhandled links to a simple product. */
(function () {
    'use strict';

    const resolving = new WeakSet();
    const allowedData = new Set(['data-caatc-simple', 'data-product_id', 'data-product_sku', 'data-quantity', 'data-success_message']);
    const blocked = 'form, [inert], [contenteditable="true"], [data-wp-interactive="woocommerce/product-button"], [data-wp-interactive="woocommerce/add-to-cart-with-options"], [data-caatc-native], .disabled, [aria-disabled="true"]';
    const productTypes = /(?:^|\s)product[_-]type[_-](?!simple(?:\s|$))\S+/;

    function readLink(button, cfg) {
        const viewAction = 'woocommerce/product-collection::actions.viewProduct';
        const isViewLink = button.getAttribute('data-wp-on--click') === viewAction;
        if (button.closest(blocked) || button.hasAttribute('download') || button.hasAttribute('onclick') ||
            button.relList.contains('external') || (button.matches('.wc-interactive') && !isViewLink)) return;
        for (const attr of button.attributes) {
            if (attr.name.startsWith('data-') && !allowedData.has(attr.name) &&
                !(isViewLink && attr.name === 'data-wp-on--click')) return;
        }
        const target = button.getAttribute('target') || document.querySelector('base[target]')?.target;
        if (target && target.toLowerCase() !== '_self') return;

        const url = new URL(button.href, document.baseURI);
        const here = new URL(location.href);
        const base = cfg.store_base_url ? new URL(cfg.store_base_url, document.baseURI) : null;
        if (url.origin !== here.origin || url.username || url.password || url.hash ||
            (url.pathname !== here.pathname && (!base || url.origin !== base.origin || url.pathname !== base.pathname))) return;
        const ids = url.searchParams.getAll('add-to-cart');
        if (ids.length !== 1 || !/^[1-9]\d*$/.test(ids[0]) || !Number.isSafeInteger(Number(ids[0]))) return;
        const quantities = url.searchParams.getAll('quantity');
        if (quantities.length > 1) return;
        // Keep coupon links, product options, redirects and other combined actions with their owner.
        const contextKeys = /^(?:s|post_type|p|page_id|paged|product-page|orderby|min_price|max_price|rating_filter|filter_[\w-]+|query_type_[\w-]+|lang)$/;
        for (const [key, value] of url.searchParams) {
            if (key !== 'add-to-cart' && key !== 'quantity' &&
                (!contextKeys.test(key) || !here.searchParams.getAll(key).includes(value))) return;
        }
        const id = ids[0];
        if ((button.dataset.product_id && button.dataset.product_id !== id) ||
            (button.dataset.caatcSimple && button.dataset.caatcSimple !== id)) return;
        const card = button.closest('.product,.wc-block-grid__product,.product-col,.porto-tb-item');
        if (productTypes.test(button.className) || (card && (productTypes.test(card.className) ||
            card.querySelector('form.cart, .variations, input[name="quantity"], select[name], input[type="file"]')))) return;
        const attrQty = button.dataset.quantity;
        if (quantities.length && attrQty && Number(quantities[0]) !== Number(attrQty)) return;
        const quantity = quantities[0] || attrQty || '1';
        if (!/^(?:\d+(?:\.\d+)?|\.\d+)$/.test(quantity) || Number(quantity) <= 0 || !Number.isFinite(Number(quantity))) return;
        return {button, productId:Number(id), quantity};
    }

    function purchase(item) {
        return !item.button.dispatchEvent(new CustomEvent('caatc:add-simple-product', {
            bubbles:true, cancelable:true, detail:item
        }));
    }

    function clickedItem(event, cfg, requireMarker) {
        if (!cfg || !cfg.plain_loop_links || cfg.cart_redirect_after_add || event.defaultPrevented ||
            !event.cancelable || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const button = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!button || !!button.dataset.caatcSimple !== requireMarker ||
            !button.getAttribute('href').includes('add-to-cart=')) return;
        try { return readLink(button, cfg); } catch (invalidUrl) { return; }
    }

    // Only own links whose simple-product handler was verified while WooCommerce
    // rendered the button. A theme may otherwise start a second cart request on click.
    window.addEventListener('click', function (event) {
        const item = clickedItem(event, window.caatcCartTools || window.custom_ajax_params, true);
        if (!item) return;
        const $ = window.jQuery;
        if ($ && $(document.body).triggerHandler('should_send_ajax_request.adding_to_cart', [$(item.button)]) === false) {
            event.preventDefault();
            event.stopImmediatePropagation();
            $(document.body).trigger('ajax_request_not_sent.adding_to_cart', [false, false, $(item.button)]);
            return;
        }
        if (purchase(item)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // Unmarked builder links leave other handlers first refusal. If nobody
    // handled the click, verify the product type before scheduling a purchase.
    window.addEventListener('click', async function (event) {
        const cfg = window.caatcCartTools || window.custom_ajax_params;
        const item = clickedItem(event, cfg, false);
        if (!item) return;
        const button = item.button;
        if (!cfg.loop_product_endpoint || !window.fetch || !window.AbortController) return;
        const endpoint = new URL(cfg.loop_product_endpoint, document.baseURI);
        if (endpoint.origin !== location.origin) return;

        event.preventDefault();
        if (resolving.has(button)) return;
        resolving.add(button);
        const originalUrl = button.href;
        const originalPage = location.href;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 2500);
        try {
            const result = await fetch(endpoint.href, {
                method:'POST', credentials:'same-origin', cache:'no-store', redirect:'error',
                body:new URLSearchParams({product_id:String(item.productId)}), signal:controller.signal
            });
            if (result.ok) {
                const response = await result.json();
                if (button.isConnected && location.href === originalPage && button.href === originalUrl &&
                    response.success && response.data?.eligible === true && purchase(item)) return;
            }
        } catch (error) {
            // Only an eligibility read was attempted. Navigation still performs the original purchase once.
        } finally {
            clearTimeout(timeout);
            resolving.delete(button);
        }
        if (button.isConnected && location.href === originalPage && button.href === originalUrl) {
            location.assign(originalUrl);
        }
    });
}());
