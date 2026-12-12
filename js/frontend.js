/* Product forms and cart dialog. */
(function ($) {
    'use strict';
    // Cached pages from older versions can still reference the previous script dependencies.
    const {__, sprintf} = (window.wp && window.wp.i18n) || {
        __: value => value,
        sprintf: (format, value) => format.replace('%s', () => String(value))
    };
    function initialize() {
        var cfg = window.caatcCartTools || window.custom_ajax_params;
        if (!cfg) return;
        function consent(category, service) {
            return typeof window.caatcHasConsent === 'function' && window.caatcHasConsent(category, service);
        }
        if (typeof cfg.recommendation_endpoint === 'undefined' && cfg.enable_recommendations && cfg.cart_endpoint) {
            const endpoint = new URL(cfg.cart_endpoint, document.baseURI);
            if (endpoint.origin === window.location.origin && endpoint.searchParams.get('wc-ajax') === 'caatc_add') {
                endpoint.searchParams.set('wc-ajax', 'caatc_recommendations');
                cfg.recommendation_endpoint = endpoint.href;
            }
        }
        var timer = null;
        var queue = Promise.resolve();
        var pending = new WeakMap();
        function serializeCart(task) {
            if (navigator.locks && window.isSecureContext) return navigator.locks.request('caatc-cart', task);
            return task();
        }
        var sequence = 0;
        var lastFocused = null;
        var submittingButton = null;

        let popupDetailsRequest = null;
        function closePopup() {
            if (popupDetailsRequest) {
                popupDetailsRequest.abort();
                popupDetailsRequest = null;
            }
            if (timer) { clearTimeout(timer); timer = null; }
            $(document).off('keydown.caatc');
            $('#custom_savings_popup').remove();
            if (lastFocused && lastFocused.isConnected) {
                // Porto also renders loop actions as spans. Allow a programmatic return to the purchased item.
                if (lastFocused.matches('span[role="button"]:not([tabindex])')) {
                    const trigger = lastFocused;
                    trigger.tabIndex = -1;
                    trigger.addEventListener('blur', () => trigger.removeAttribute('tabindex'), {once:true});
                }
                lastFocused.focus({preventScroll:true});
            }
            lastFocused = null;
        }
        function text(tag, cls, value) { return $('<' + tag + '>').addClass(cls || '').text(value == null ? '' : String(value)); }
        var pendingStats = {};
        var statsTimer = null;
        function flushStats() {
            clearTimeout(statsTimer);
            statsTimer = null;
            var types = Object.keys(pendingStats);
            if (!types.length) return;
            if (!consent('statistics')) {
                pendingStats = {};
                return;
            }
            var body = new URLSearchParams();
            body.set('nonce', cfg.nonce);
            body.set('action', 'caatc_record_stats');
            types.forEach(function (type) { body.set('events[' + type + ']', pendingStats[type]); });
            pendingStats = {};
            // Dispatch before navigation without blocking the next screen.
            var endpoint = cfg.statistics_endpoint || cfg.ajax_url;
            if (navigator.sendBeacon && navigator.sendBeacon(endpoint, body)) return;
            if (window.fetch) {
                window.fetch(endpoint, {method: 'POST', body: body, credentials: 'same-origin', keepalive: true}).catch(function () {});
            } else {
                $.post(endpoint, body.toString());
            }
        }
        function stat(name) {
            if (cfg.local_statistics_mode !== 'detailed' || !consent('statistics')) return;
            pendingStats[name] = (pendingStats[name] || 0) + 1;
            if (pendingStats[name] >= 20 || name !== 'button_continue_shopping') {
                flushStats();
            } else if (!statsTimer) {
                statsTimer = setTimeout(flushStats, 4000);
            }
        }
        if (cfg.local_statistics_mode === 'detailed') {
            window.addEventListener('pagehide', flushStats);
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'hidden') flushStats();
            });
        }
        function layoutVariant() {
            if (!cfg.test_popup_layout || !consent('statistics')) return 'standard';
            // Remember only the successful cart's assignment. A new guest cart is randomized again.
            try {
                const cartCookie = document.cookie.split(';').some(part => part.trim().startsWith('woocommerce_items_in_cart='));
                const saved = cartCookie && sessionStorage.getItem('caatc-popup-layout');
                if (saved === 'previous' || saved === 'new') return saved;
            } catch (ignore) {}
            return Math.random() < .5 ? 'previous' : 'new';
        }
        function setLayout(modal, variant) {
            const buttons = modal.find('.custom_popup-buttons');
            modal.toggleClass('caatc-enhanced', variant !== 'previous');
            if (variant === 'previous') buttons.find('.button_view_cart').prependTo(buttons);
            else buttons.find('.button_view_cart').appendTo(buttons);
        }
        function setState(state, message, response) {
            var modal = $('#custom_savings_popup');
            if (!modal.length) return;
            if (state === 'success' && response && response.popup_variant) {
                setLayout(modal, response.popup_variant);
                if (cfg.test_popup_layout && consent('statistics')) {
                    try { sessionStorage.setItem('caatc-popup-layout', response.popup_variant); } catch (ignore) {}
                }
            }
            const modern = modal.hasClass('caatc-enhanced');
            const copy = modern ? cfg : (cfg.classic_popup || cfg);
            const heading = (response && response.cart_confirmation) || (modern && state !== 'success') ? __('Your cart', 'cart-tools-for-woocommerce') : (copy.popup_heading || __('Your cart', 'cart-tools-for-woocommerce'));
            modal.find('.caatc-heading').text(heading);
            const status = response && response.cart_confirmation ? __('Your cart has been updated.', 'cart-tools-for-woocommerce') : copy.popup_message;
            modal.find('.caatc-status').attr('data-state', state).text(state === 'success' ? status : message);
            modal.find('.button_continue_shopping').text(copy.button_continue_shopping);
            modal.find('.recommended-products h3').text(copy.recommendation_title);
            modal.find('.caatc-navigation').each(function () {
                if (state === 'success' || state === 'unknown') {
                    this.href = this.dataset.dest;
                    this.removeAttribute('aria-disabled');
                    this.removeAttribute('tabindex');
                }
            });
            if (state === 'success' && response && response.popup_summary) {
                const summary = response.popup_summary;
                const amounts = $('<dl>', {'class':'caatc-amounts'});
                amounts.append(text('dt', '', __('Shipping', 'cart-tools-for-woocommerce')), text('dd', '', summary.shipping));
                if (summary.method) amounts.find('dd').append(text('small', '', summary.method));
                amounts.append(text('dt', 'caatc-total', summary.total_label), text('dd', 'caatc-total', summary.total));
                const area = modal.find('.caatc-cart-summary').empty().append(amounts);
                if (summary.hint) area.append(text('p', 'caatc-shipping-hint', summary.hint));
            }
            if (state === 'success' && response && response.product_name) {
                modal.find('.caatc-item').removeAttr('hidden');
                modal.find('.caatc-product-name').text(response.product_name);
                modal.find('img.main_product_image').attr('alt', response.product_name);
            }
            if (state === 'success' && response && response.product_image_url) {
                let image = modal.find('.main_product_image');
                if (!image.length) {
                    image = $('<img>', {'class':'main_product_image', decoding:'async', alt:response.product_name || ''});
                    modal.find('.caatc-item').prepend(image);
                }
                image.attr('src', response.product_image_url);
            }
            if (state === 'success' && response && Number(response.quantity) > 0) {
                /* translators: %s: Quantity of this product. */
                modal.find('.caatc-quantity').text(sprintf(__('Quantity: %s', 'cart-tools-for-woocommerce'), response.quantity));
                modal.find('.caatc-item').removeAttr('hidden');
            }
            if (state === 'success' && cfg.enable_popup_auto_close && Number(cfg.popup_auto_close_delay) > 0) {
                if (timer) clearTimeout(timer);
                timer = setTimeout(closePopup, Number(cfg.popup_auto_close_delay) * 1000);
            }
        }
        function loadPopupDetails(productId, token, modal) {
            if (!modal || !cfg.recommendation_endpoint) return;
            const area = token ? modal.querySelector('.recommended-products') : null;
            if (!area && !cfg.show_popup_payment_icons) return;
            // Let the confirmed cart update and the theme's own listeners finish first.
            window.setTimeout(function () {
                if (!modal.isConnected) return;
                const data = area ? {product_id:productId, token:token} : {};
                if (cfg.show_popup_payment_icons) data.include_payment_icons = '1';
                const request = $.ajax({
                    type:'POST', url:cfg.recommendation_endpoint,
                    dataType:'json', timeout:10000, data:data
                });
                popupDetailsRequest = request;
                request.done(function (response) {
                    if (!modal.isConnected || !response || !response.success || !response.data) return;
                    const details = response.data;
                    if (cfg.show_popup_payment_icons && typeof details.payment_icons === 'string' && details.payment_icons) {
                        modal.querySelector('.custom_popup-buttons').insertAdjacentHTML('afterend', details.payment_icons);
                    }
                    // Previously cached frontends use the plain recommendation array.
                    const products = Array.isArray(details) ? details : details.recommendations;
                    if (!area || !Array.isArray(products) || !products.length) return;
                    const list = $('<div>', {'class':'recommended-list'});
                    products.forEach(function (item) {
                        const link = $('<a>', {href:item.url, 'class':'recommendation-click'});
                        if (item.img) link.append($('<img>', {
                            src:item.img, alt:item.title, loading:cfg.enable_lazy_load_recommendations ? 'lazy' : 'eager', decoding:'async'
                        }));
                        link.append(text('span', 'rec-title', item.title));
                        list.append($('<div>', {'class':'recommended-item'}).append(link));
                    });
                    $(area).append(list).prop('hidden', false);
                }).always(function () {
                    if (popupDetailsRequest === request) popupDetailsRequest = null;
                });
            }, 0);
        }
        function applyThemeFonts(dialog, form, button) {
            const product = form.closest('.product, .wp-block-woocommerce-single-product, [data-block-name="woocommerce/single-product"], article, main') || form.parentElement;
            const textSource = product.querySelector('.woocommerce-product-details__short-description p, .wp-block-post-excerpt__excerpt')
                || product.querySelector('.woocommerce-product-details__short-description')
                || form.closest('.summary, .product-summary-wrap, .wp-block-post-content')
                || product;
            const priceSource = form.querySelector('.woocommerce-variation-price .amount')
                || product.querySelector('.price ins .amount, .wp-block-woocommerce-product-price ins .amount')
                || product.querySelector('.price .amount, .wp-block-woocommerce-product-price .amount, .wc-block-components-product-price__value');
            dialog.style.setProperty('--caatc-text-font', getComputedStyle(textSource).fontFamily);
            dialog.style.setProperty('--caatc-button-font', getComputedStyle(button).fontFamily);
            if (priceSource) dialog.style.setProperty('--caatc-price-font', getComputedStyle(priceSource).fontFamily);

            const title = product.querySelector('.product_title, .wp-block-post-title, h1.entry-title');
            if (title) dialog.querySelector('.caatc-heading').style.fontFamily = getComputedStyle(title).fontFamily;
            const recommendations = dialog.querySelector('.recommended-products h3');
            if (recommendations) {
                const heading = product.querySelector('.related.products > h2, .up-sells > h2, .woocommerce-Tabs-panel h3, h3.wp-block-heading') || title;
                if (heading) recommendations.style.fontFamily = getComputedStyle(heading).fontFamily;
            }
        }
        function openPopup(productName, imageUrl, variant, form, button, mainProductForm) {
            if (!cfg.enable_popup) return;
            closePopup();
            lastFocused = submittingButton || document.activeElement;
            const modern = variant !== 'previous';
            const copy = modern ? cfg : (cfg.classic_popup || cfg);
            var overlay = $('<div>', { id: 'custom_savings_popup', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'caatc-popup-heading' }).toggleClass('caatc-enhanced', modern);
            var content = $('<div>', { 'class': 'custom_popup-content' });
            var close = $('<button>', { id: 'custom_close_popup', type: 'button', 'aria-label': __('Close', 'cart-tools-for-woocommerce') }).text('×');
            const heading = text('h2', 'caatc-heading', modern ? __('Your cart', 'cart-tools-for-woocommerce') : (copy.popup_heading || __('Your cart', 'cart-tools-for-woocommerce'))).attr('id', 'caatc-popup-heading');
            const status = text('p', 'caatc-status', __('Adding to cart …', 'cart-tools-for-woocommerce')).attr({role:'status', 'aria-live':'polite', 'data-state':'pending'});
            const header = $('<div>', {'class':'caatc-header'});
            overlay.toggleClass('caatc-neutral', cfg.cart_skin === 'neutral');
            if (cfg.cart_skin !== 'neutral') {
                const coast = $('<span>', {'class':'caatc-coast', 'aria-hidden':'true'});
                ['sun','beam','shore','tower','lantern','sea'].forEach(part => coast.append($('<i>', {'class':'caatc-' + part})));
                header.append(coast);
            }
            header.append(heading, status);
            const item = $('<div>', {'class':'caatc-item'});
            if (imageUrl) item.append($('<img>', { 'class':'main_product_image', src:imageUrl, alt:productName || '', decoding:'async' }));
            const details = $('<div>', {'class':'caatc-item-details'});
            details.append(text('p', 'caatc-product-name', productName), text('span','caatc-quantity',''));
            item.append(details);
            if (!imageUrl && !productName) item.attr('hidden','hidden');
            content.append(close, header, item);
            content.append($('<div>', {'class':'caatc-cart-summary'}));
            var buttons = $('<div>', { 'class': 'custom_popup-buttons' });
            buttons.append($('<a>', { 'data-dest': cfg.checkout_url, tabindex: -1, 'class': 'custom_button button_checkout caatc-navigation', 'aria-disabled': 'true' }).text(cfg.button_checkout));
            buttons.append($('<button>', { type: 'button', id: 'custom_continue_shopping', 'class': 'custom_button button_continue_shopping' }).text(copy.button_continue_shopping));
            buttons.append($('<a>', { 'data-dest': cfg.cart_url, tabindex: -1, 'class': 'custom_button button_view_cart caatc-navigation', 'aria-disabled': 'true' }).text(cfg.button_view_cart));
            content.append(buttons);
            if (variant === 'previous') { overlay.removeClass('caatc-enhanced'); buttons.find('.button_view_cart').prependTo(buttons); }
            if (cfg.enable_recommendations && cfg.recommendation_endpoint) {
                const area = $('<div>', {'class':'recommended-products', hidden:true});
                area.append(text('h3', '', copy.recommendation_title));
                content.append(area);
            }
            overlay.append(content);
            if (!mainProductForm) applyThemeFonts(overlay[0], form, button);
            overlay.css('display', 'flex').appendTo('body');
            close.on('click', closePopup);
            content.find('#custom_continue_shopping').on('click', function () { stat('button_continue_shopping'); closePopup(); });
            if (cfg.enable_popup_close_on_outside_click) overlay.on('mousedown', function (e) { if (e.target === overlay[0]) closePopup(); });
            $(document).on('keydown.caatc', function (e) {
                if (e.key === 'Escape') closePopup();
                if (e.key === 'Tab' && $('#custom_savings_popup').length) {
                    var focusable = content.find('a:not([aria-disabled="true"]), button:not(:disabled)').filter(':visible');
                    if (!focusable.length) return;
                    var first = focusable[0], last = focusable[focusable.length - 1];
                    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
                }
            });
            if (!mainProductForm) {
                close.trigger('focus');
                return;
            }
            // Reading fonts and moving focus can force a full product-page layout.
            // The complete dialog is already visible and its controls are bound.
            return function () {
                if (!overlay[0].isConnected) return;
                if (form.isConnected && button.isConnected) applyThemeFonts(overlay[0], form, button);
                if (!overlay[0].contains(document.activeElement)) close[0].focus({preventScroll:true});
            };
        }
        $(document).on('click', '#custom_savings_popup a[aria-disabled="true"]', function (e) { e.preventDefault(); });
        function report(state, message, current) {
            if (cfg.enable_popup && current === sequence && $('#custom_savings_popup').length) setState(state, message);
            else if (state !== 'success') {
                const notice = $('<p>', {role: 'alert', 'class':'woocommerce-error caatc-notice'}).text(message);
                if (submittingButton && submittingButton.isConnected) $(submittingButton).before(notice);
                else $('form.cart').first().before(notice);
            }
        }
        function track(data) {
            if ((!cfg.ga4_opt_in && !cfg.meta_opt_in) || data.unit_price == null || !data.currency) return;
            const quantity = Number(data.quantity);
            const price = Number(data.unit_price);
            const value = price * quantity;
            try {
                if (cfg.ga4_opt_in && consent('statistics', 'google-analytics') && typeof window.gtag === 'function') {
                    window.gtag('event', 'add_to_cart', {currency:data.currency, value:value, items:[{
                        item_id:String(data.item_id), item_name:data.product_name, price:price, quantity:quantity
                    }]});
                }
            } catch (ignore) {}
            try {
                if (cfg.meta_opt_in && consent('marketing', 'facebook-pixel') && typeof window.fbq === 'function') {
                    window.fbq('track', 'AddToCart', {content_ids:[String(data.item_id)], content_type:'product', value:value, currency:data.currency});
                }
            } catch (ignore) {}
        }
        function hasBlockMiniCart() {
            return Boolean(document.querySelector('.wc-block-mini-cart, .wp-block-woocommerce-mini-cart, [data-wp-interactive="woocommerce/mini-cart"]'));
        }

        function fragmentMode() {
            if (cfg.fragment_mode !== 'auto' && cfg.fragment_mode !== 'block') return 'classic';
            // A mixed header can contain a desktop block and a classic mobile cart.
            if (window.wc_cart_fragments_params || document.querySelector('.widget_shopping_cart, .widget_shopping_cart_content, .woocommerce-mini-cart, .porto-mini-cart, #mini-cart')) {
                return 'classic';
            }
            return cfg.fragment_mode === 'block' || hasBlockMiniCart() ? 'block' : 'classic';
        }

        function announceCartUpdate(data, button, blockCart) {
            const body = document.body;
            const args = [data.fragments, data.cart_hash, button];
            if (!blockCart) {
                $(body).trigger('added_to_cart', args);
                return;
            }

            // Older cart listeners listen on body. The interactivity mini-cart
            // listens on document; only its own jQuery bridge normally bubbles.
            let translated = false;
            let bubblesToDocument = false;
            const eventName = 'wc-blocks_added_to_cart';
            function markTranslated(event) {
                translated = true;
                if (event.bubbles) bubblesToDocument = true;
            }
            body.addEventListener(eventName, markTranslated, true);
            try {
                $(body).trigger('added_to_cart', args);
            } finally {
                body.removeEventListener(eventName, markTranslated, true);
            }
            if (bubblesToDocument) return;
            if (translated && !document.querySelector('[data-wp-on-document--wc-blocks_added_to_cart]')) return;

            // A body-only translation already refreshed legacy block listeners.
            // Deliver the missing signal directly to the document in that case.
            const target = translated ? document : body;
            target.dispatchEvent(new CustomEvent(eventName, {
                bubbles: true, cancelable: true, detail: { preserveCartData: false }
            }));
        }

        // Let the confirmed dialog paint before Woo and the theme redraw their cart widgets.
        // Keep the update inside the cart queue. Flush synchronously before navigation or interaction.
        function afterConfirmationFrame(modal, update) {
            if (!modal || !modal.isConnected || document.visibilityState !== 'visible' || !window.requestAnimationFrame) {
                return update();
            }
            return new Promise((resolve, reject) => {
                let finished = false;
                let frame;
                const interactions = ['click', 'keydown', 'submit'];
                function flush() {
                    if (finished) return;
                    finished = true;
                    window.cancelAnimationFrame(frame);
                    window.clearTimeout(timeout);
                    window.removeEventListener('pagehide', flush);
                    document.removeEventListener('visibilitychange', onVisibilityChange);
                    for (const type of interactions) document.removeEventListener(type, flush, true);
                    try {
                        update();
                        resolve();
                    } catch (error) {
                        reject(error);
                    }
                }
                function onVisibilityChange() {
                    if (document.visibilityState !== 'visible') flush();
                }
                window.addEventListener('pagehide', flush);
                document.addEventListener('visibilitychange', onVisibilityChange);
                for (const type of interactions) document.addEventListener(type, flush, true);
                // Some visible tabs stop delivering frames. The cart lock must still be released.
                const timeout = window.setTimeout(flush, 80);
                frame = window.requestAnimationFrame(() => {
                    frame = window.requestAnimationFrame(flush);
                });
            });
        }

        function updateCartDisplays(data, button, blockCart) {
            if (!window.wc_add_to_cart_params || !cfg.wc_fragments_handler) {
                Object.entries(data.fragments || {}).forEach(([selector, html]) => {
                    try { $(selector).replaceWith(html); } catch (ignore) {}
                });
            }
            if (window.caatcSideCart) {
                document.dispatchEvent(new CustomEvent('caatc:cart-added', {
                    detail: {count: data.cart_count, hash: data.cart_hash, cart: data.side_cart || null}
                }));
            }
            announceCartUpdate(data, button, blockCart || hasBlockMiniCart());
            track(data);
        }

        // A classic archive button already belongs to Woo's native AJAX queue. Attach the
        // dialog to that request, leaving the mutation, validation and cart events to Woo.
        function registerLoopPopup() {
            if (!(cfg.loop_popup || cfg.porto_loop_popup) || !cfg.enable_popup || !window.wc_add_to_cart_params ||
                window.wc_add_to_cart_params.cart_redirect_after_add === 'yes') return;
            const active = new Map();
            const byButton = new WeakMap();
            const nativeButtons = new WeakSet();
            const isPorto = cfg.is_porto || !!cfg.porto_loop_popup;
            const portoMasks = new WeakSet();
            const cancelled = new WeakMap();
            const metadata = '#caatc-loop-confirmation';
            const body = $(document.body);
            function loopCard(button) {
                if (!button || !button.matches('.add_to_cart_button.ajax_add_to_cart:not(.wc-interactive):not(.disabled):not(:disabled)') ||
                    button.closest('form.cart,.quickview-wrap,#custom_savings_popup,[data-wp-interactive="woocommerce/product-button"]')) return null;
                return button.closest('.product,.wc-block-grid__product,.porto-tb-item,.product-col') || button.parentElement;
            }
            function clearPortoLoading(entry) {
                const button = entry.button;
                if (!isPorto || !button.classList.contains('product-adding')) return;
                button.classList.remove('product-adding');
                $(entry.card).find('.product-image .loader-container').hide();
                const mask = document.getElementById('loading-mask');
                if (mask && mask !== entry.previousMask) portoMasks.add(mask);
                if (mask && portoMasks.has(mask) &&
                    !document.querySelector('.product-adding.viewcart-style-2, .product-adding.viewcart-style-3')) mask.remove();
            }
            // With a real pointer click, microtasks can run between listeners. Porto
            // installs its mask at document; window runs after that delegate.
            if (isPorto) window.addEventListener('click', function (event) {
                const button = event.target instanceof Element && event.target.closest('.add_to_cart_button');
                const entry = button && (byButton.get(button) || cancelled.get(button));
                if (entry) clearPortoLoading(entry);
            });
            body.on('should_send_ajax_request.adding_to_cart', function (event, button) {
                const trigger = button && button[0];
                if (!trigger || event.result === false) return;
                const entry = byButton.get(trigger);
                if (entry) {
                    Promise.resolve().then(() => clearPortoLoading(entry));
                    return false;
                }
                // Woo calls this gate synchronously immediately before its public adding event.
                nativeButtons.add(trigger);
                Promise.resolve().then(() => nativeButtons.delete(trigger));
            });
            body.on('ajax_request_not_sent.adding_to_cart', function (event, fragments, hash, source) {
                const button = source && source[0];
                const card = loopCard(button);
                if (!isPorto || !card || byButton.has(button)) return;
                nativeButtons.delete(button);
                // Woo cancelled before the POST. Porto may still add its click mask
                // even though no completion event will ever remove it.
                const entry = {button, card, previousMask:document.getElementById('loading-mask')};
                cancelled.set(button, entry);
                setTimeout(function () {
                    if (cancelled.get(button) !== entry) return;
                    clearPortoLoading(entry);
                    cancelled.delete(button);
                }, 0);
            });
            body.on('adding_to_cart.caatcLoop', function (event, source, data) {
                const button = source && source[0];
                if (!button || !nativeButtons.delete(button) || !data || data.action === 'caatc_add' ||
                    !Number(data.product_id)) return;
                const card = loopCard(button);
                if (!card || byButton.has(button)) return;
                cancelled.delete(button);
                const ticket = String(++sequence);
                const variant = layoutVariant();
                const entry = {button, card, ticket, variant, previousMask:document.getElementById('loading-mask'),
                    quantity:data.quantity || 1, productId:data.product_id, modal:null};
                byButton.set(button, entry);
                active.set(ticket, entry);
                data.caatc_loop_nonce = cfg.nonce;
                data.caatc_loop_ticket = ticket;
                data.caatc_loop_variant = variant;
                // The native handler starts or queues its request within the event. Leave
                // lookalike events from other transports to their original handlers.
                Promise.resolve().then(function () {
                    if (!entry.native && !Array.from(active.values()).some(item => item.native)) {
                        byButton.delete(button);
                        active.delete(ticket);
                        return;
                    }
                    clearPortoLoading(entry);
                    if (!active.has(ticket) || String(sequence) !== ticket) return;
                    const title = card.querySelector('.woocommerce-loop-product__title,.product-loop-title,.post-title a');
                    const image = card.querySelector('.product-image img,img.wp-post-image,img.attachment-woocommerce_thumbnail');
                    submittingButton = button;
                    openPopup(title ? title.textContent.trim() : '', image && (image.currentSrc || image.src), variant, card, button, false);
                    entry.modal = document.getElementById('custom_savings_popup');
                });
            });
            // Porto's document-level handler consumes *all* product-adding buttons, even those still queued.
            if (isPorto) body.on('added_to_cart.caatcLoop', function () { active.forEach(clearPortoLoading); });

            $.ajaxPrefilter('json', function (options, original, xhr) {
                const ticket = original.data && original.data.caatc_loop_ticket;
                const entry = active.get(ticket);
                if (!entry || String(options.type).toUpperCase() !== 'POST') return;
                const nativeUrl = window.wc_add_to_cart_params.wc_ajax_url;
                if (!nativeUrl) return;
                const url = new URL(options.url, document.baseURI);
                const expected = new URL(nativeUrl.replace('%%endpoint%%', 'add_to_cart'), document.baseURI);
                if (url.origin !== expected.origin || url.pathname !== expected.pathname ||
                    Array.from(expected.searchParams).some(([key, value]) => url.searchParams.get(key) !== value)) return;
                entry.native = true;
                function currentDialog() {
                    return String(sequence) === ticket && entry.modal && entry.modal.isConnected;
                }
                // This callback runs before Woo broadcasts or stores the fragments. Only its
                // ordinary HTML fragments should reach mini-carts, extensions and sessionStorage.
                xhr.done(function (response) {
                    const fragments = response && response.fragments;
                    let detail;
                    if (fragments && typeof fragments[metadata] === 'string') {
                        const holder = document.createElement('template');
                        holder.innerHTML = fragments[metadata];
                        delete fragments[metadata];
                        const payload = holder.content.querySelector('template' + metadata);
                        try {
                            if (payload) detail = JSON.parse(payload.content.textContent);
                        } catch (ignore) {}
                    }
                    if (!currentDialog()) return;
                    if (response && response.error) {
                        setState('error', __('This item could not be added. Please check your selection.', 'cart-tools-for-woocommerce'));
                    } else if (fragments && response.cart_hash) {
                        const confirmed = detail && String(detail.ticket) === ticket ? detail : {quantity:entry.quantity};
                        setState('success', cfg.popup_message, confirmed);
                        loadPopupDetails(confirmed.product_id || entry.productId, confirmed.recommendation_token, entry.modal);
                    } else {
                        setState('unknown', __('No confirmation was received. Please check your cart before adding the item again.', 'cart-tools-for-woocommerce'));
                    }
                }).fail(function () {
                    if (currentDialog()) setState('unknown', __('No confirmation was received. Please check your cart before adding the item again.', 'cart-tools-for-woocommerce'));
                }).always(function () {
                    clearPortoLoading(entry);
                    entry.button.classList.remove('loading');
                    byButton.delete(entry.button);
                    active.delete(ticket);
                });
            });
        }

        let nonceRefreshAt = Number(cfg.nonce_refresh_at) * 1000;
        let nonceRequest = null;
        let nextNonceAttempt = 0;

        function refreshCartNonce() {
            if (nonceRequest) return nonceRequest;
            nonceRequest = (async function () {
                const fresh = await $.ajax({url:cfg.nonce_endpoint, dataType:'json', cache:false, timeout:8000});
                if (!fresh || !fresh.success || !fresh.data || !fresh.data.nonce) {
                    throw new Error(__('Invalid response while refreshing the cart token.', 'cart-tools-for-woocommerce'));
                }
                cfg.nonce = fresh.data.nonce;
                // A network response is fresh. Its relative lifetime also works on devices
                // with a clock that differs from the shop server's.
                const seconds = Number(fresh.data.nonce_refresh_in);
                nonceRefreshAt = Number.isFinite(seconds) ? Date.now() + seconds * 1000 : 0;
                return cfg.nonce;
            })().finally(function () { nonceRequest = null; });
            return nonceRequest;
        }

        function needsCartNonce() {
            return cfg.nonce_endpoint && nonceRefreshAt > 0 && Date.now() >= nonceRefreshAt;
        }

        function prepareCartNonce() {
            if (!nonceRequest) {
                if (!needsCartNonce() || Date.now() < nextNonceAttempt) return null;
                nextNonceAttempt = Date.now() + 15000;
            }
            // If a read failed, the server can still accept the existing token.
            return refreshCartNonce().catch(function () {});
        }

        function supportedProductForm(form) {
            const element = form[0];
            if (cfg.cart_redirect_after_add || element.method !== 'post' || element.hasAttribute('target') || element.hasAttribute('onsubmit') ||
                element.matches('[data-wp-on--submit],[data-wp-on-async--submit]') ||
                element.closest('[data-caatc-native],[data-wp-interactive="woocommerce/add-to-cart-with-options"]') ||
                Array.from(element.elements).some(field => !element.contains(field))) return;
            let button = form.find('.single_add_to_cart_button, button[name="add-to-cart"], input[type="submit"][name="add-to-cart"]').first();
            if (!button.length && form.find('input[name="add-to-cart"],input[name="product_id"]').length) {
                const submitters = form.find('button:not([type]), button[type="submit"], input[type="submit"]');
                if (submitters.length === 1) button = submitters;
            }
            if (!button.length || button[0].closest('[data-caatc-native]') || ['onclick','formaction','formmethod','formenctype','formtarget','formnovalidate']
                .some(name => button[0].hasAttribute(name))) return;
            const variable = form.hasClass('variations_form') || !!form.find('[name="variation_id"]').length;
            const productId = form.find('[name="add-to-cart"]').val() || form.find('[name="product_id"]').val() || button.attr('data-product_id') || button.val();
            if (!/^[1-9]\d*$/.test(productId)) return;
            const sameProduct = Number(cfg.product_id) === Number(productId);
            const marker = Array.from(element.querySelectorAll('[data-caatc-form-product]')).find(node =>
                Number(node.getAttribute('data-caatc-form-product')) === Number(productId));
            const markedType = marker && marker.getAttribute('data-caatc-form-type');
            if (markedType === 'native') return;
            try {
                const action = new URL(element.getAttribute('action') || location.href, document.baseURI);
                const here = new URL(location.href);
                const matches = url => action.origin === url.origin && action.pathname === url.pathname &&
                    Array.from(action.searchParams).every(([key, value]) => url.searchParams.get(key) === value);
                const productLink = form.closest('.product').find('.woocommerce-loop-product__link[href]').first().attr('href');
                const productUrl = (marker && marker.getAttribute('data-caatc-form-url')) ||
                    (sameProduct && cfg.product_url) || productLink;
                // Product shortcodes and quick views can submit to their product's canonical URL.
                if (action.origin !== here.origin || (!matches(here) && !(productUrl && matches(new URL(productUrl, document.baseURI))))) return;
            } catch (invalidAction) { return; }
            const knownType = markedType || (sameProduct ? cfg.product_type : '');
            if (knownType && knownType !== (variable ? 'variable' : 'simple')) return;
            if (!variable && !knownType && !form.closest('.product-type-simple').length) return;
            if (form.find('input[type="file"]').length || form.find(':input[name]:enabled').toArray().some(function (field) {
                if (field.type === 'submit' || field.closest('.woovr-variations') && field.type === 'radio') return false;
                return !/^(quantity|add-to-cart|product_id|variation_id|attribute_.+)$/.test(field.name);
            })) return;
            const variantId = form.find('[name="variation_id"]').val() || 0;
            return {button, variable, productId, sameProduct, variantId};
        }

        function productFormIsParsed(form) {
            if (document.readyState !== 'loading') return true;
            // An incomplete form may still receive incompatible add-on fields.
            let node = form;
            while (node !== document.body && !node.nextSibling) node = node.parentElement;
            return node !== document.body;
        }

        $(document).on('pointerover.caatcNonce pointerdown.caatcNonce focusin.caatcNonce', 'form.cart .single_add_to_cart_button', function () {
            if (!needsCartNonce() || nonceRequest || Date.now() < nextNonceAttempt) return;
            if (this.matches(':disabled,.disabled,.wc-variation-selection-needed,.wc-variation-is-unavailable')) return;
            const form = this.closest('form.cart');
            if (!productFormIsParsed(form)) return;
            const details = supportedProductForm($(form));
            if (details && details.button[0] === this && (!details.variable || Number(details.variantId))) prepareCartNonce();
        });

        function claimProductForm(event, element, submitter) {
            if (!event.cancelable || event.defaultPrevented || !(element instanceof HTMLFormElement) ||
                !productFormIsParsed(element)) return;
            const form = $(element);
            const details = supportedProductForm(form);
            if (!details) return;
            const {button, variable, variantId} = details;
            if ((submitter && submitter !== button[0]) ||
                (!submitter && element.querySelectorAll('button:not([type]), button[type="submit"], input[type="submit"]').length !== 1)) return;
            // Woo owns the notice for an unavailable or incomplete variation.
            if (button.is(':disabled,.disabled,[aria-disabled="true"],.wc-variation-selection-needed,.wc-variation-is-unavailable') ||
                (variable && !Number(variantId))) return;

            // Stop the corresponding native form submission and any delegated theme AJAX mutation.
            // Fire the standard validation UI even if a theme normally submits from its click handler.
            event.preventDefault();
            event.stopImmediatePropagation();
            if (!element.noValidate && !element.reportValidity()) return;
            const quantity = form.find('[name="quantity"]').val() || '1';
            const variation = {};
            form.serializeArray().forEach(field => {
                if (field.name.startsWith('attribute_') && (field.value || !cfg.minimize_request)) variation[field.name] = field.value;
            });
            queuePurchase(element, details, quantity, variation);
        }

        // Capture before document, body, form, and button delegates. Keyboard submission
        // and requestSubmit use the same purchase pipeline as a pointer activation.
        window.addEventListener('click', function (event) {
            if (event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey ||
                !(event.target instanceof Element)) return;
            const button = event.target.closest('button, input[type="submit"]');
            if (!button || !button.form || (button.type !== 'submit' &&
                !(button.type === 'button' && button.matches('.single_add_to_cart_button')))) return;
            claimProductForm(event, button.form, button);
        }, true);
        window.addEventListener('submit', function (event) {
            claimProductForm(event, event.target, event.submitter);
        }, true);

        function queuePurchase(context, details, quantity, variation) {
            const {button, productId, sameProduct, variantId} = details;
            const signature = JSON.stringify([productId, variantId, quantity, variation]);
            let actions = pending.get(context);
            if (!actions) { actions = new Set(); pending.set(context, actions); }
            if (actions.has(signature)) return;
            actions.add(signature);
            const current = ++sequence;
            submittingButton = button[0];
            const container = $(context).closest('.product, .wc-block-product, .wc-block-grid__product');
            const name = container.find('.product_title,.woocommerce-loop-product__title,.wp-block-post-title').first().text() || (sameProduct ? cfg.product_name : '');
            const img = container.find('.woocommerce-product-gallery img').first().attr('src') || (sameProduct ? cfg.product_image_url : '');
            $('.caatc-notice').remove();
            button.removeClass('added').addClass('custom_loading').attr('aria-busy','true');
            const variant = layoutVariant();
            const mainProductForm = sameProduct && document.body.classList.contains('single-product') &&
                context.tagName === 'FORM' && !context.closest('dialog, [role="dialog"], .quickview-wrap, .products, .related, .upsells, .cross-sells');
            let finishPopup = openPopup(name, img, variant, context, button[0], mainProductForm);
            let cartConfirmed = false;
            let focusTimer;
            function finishPendingPopup() {
                if (!finishPopup) return;
                const finish = finishPopup;
                finishPopup = null;
                window.clearTimeout(focusTimer);
                finish();
            }
            // A different tab may hold the cart lock. Focus our visible dialog while it waits.
            if (finishPopup) focusTimer = window.setTimeout(finishPendingPopup, 48);
            const payload = {action:'caatc_add', product_id:productId, variation_id:variantId, quantity:quantity, variation:variation, popup_shown:$('#custom_savings_popup').length ? '1' : '0', popup_variant:variant, nonce:cfg.nonce};
            const sendAnalytics = (cfg.ga4_opt_in && consent('statistics', 'google-analytics')) ||
                (cfg.meta_opt_in && consent('marketing', 'facebook-pixel'));
            payload.response_mode = sendAnalytics ? 'confirmation_tracking' : 'confirmation';
            payload.fragment_mode = fragmentMode();
            function sendRequest() {
                payload.nonce = cfg.nonce;
                const request = $.ajax({type:'POST', url:cfg.cart_endpoint || cfg.ajax_url, dataType:'json', timeout:30000, data:payload});
                if (finishPopup) {
                    window.clearTimeout(focusTimer);
                    focusTimer = window.setTimeout(finishPendingPopup, 0);
                }
                return request;
            }
            async function add() {
                $(document.body).trigger('adding_to_cart', [button, payload]);
                let response;
                try {
                    const preparation = prepareCartNonce();
                    if (preparation) await preparation;
                    try {
                        response = await sendRequest();
                    } catch (rejection) {
                        const details = rejection.responseJSON && rejection.responseJSON.data;
                        if (rejection.status !== 403 || !details || details.code !== 'expired_nonce' || !cfg.nonce_endpoint) throw rejection;
                        // The server explicitly rejected this operation before touching the cart.
                        await refreshCartNonce();
                        response = await sendRequest();
                    }
                } catch (xhr) {
                    const error = xhr.responseJSON && xhr.responseJSON.data;
                    if (error && error.message) report('error', error.message, current);
                    else report('unknown', __('No confirmation was received. Please check your cart before adding the item again.', 'cart-tools-for-woocommerce'), current);
                    return;
                }
                if (!response || !response.success) {
                    report('error', response && response.data && response.data.message || cfg.error_message, current);
                    return;
                }
                const data = response.data;
                if (data.redirect_url) {
                    cartConfirmed = true;
                    updateCartDisplays(data, button, payload.fragment_mode === 'block');
                    window.location.assign(data.redirect_url);
                    return;
                }
                const modal = current === sequence ? document.getElementById('custom_savings_popup') : null;
                if (modal) setState('success', cfg.popup_message, data);
                cartConfirmed = true;
                try {
                    await afterConfirmationFrame(mainProductForm ? modal : null, () => {
                        const update = () => updateCartDisplays(data, button, payload.fragment_mode === 'block');
                        // A fast early response can precede Woo's ready handlers and the header markup.
                        if (cartListenersReady) update();
                        else pendingCartUpdates.push(update);
                    });
                } finally {
                    // An extension's cart listener may throw or close the dialog.
                    if (modal && modal.isConnected && current === sequence) {
                        loadPopupDetails(productId, data.recommendation_token, modal);
                    }
                }
            }
            queue = queue.then(() => serializeCart(add)).catch(function () {
                if (!cartConfirmed && current === sequence) {
                    report('unknown', __('Check your cart for the latest update.', 'cart-tools-for-woocommerce'), current);
                }
            }).finally(function () {
                actions.delete(signature);
                if (!actions.size) button.removeClass('custom_loading added').removeAttr('aria-busy');
            });
        }

        document.addEventListener('caatc:add-simple-product', function (event) {
            const {button, productId, quantity} = event.detail || {};
            if (!event.cancelable || event.defaultPrevented || cfg.cart_redirect_after_add ||
                !(button instanceof Element) || !/^[1-9]\d*$/.test(productId) || !(Number(quantity) > 0)) return;
            event.preventDefault();
            queuePurchase(button, {button:$(button), productId, sameProduct:false, variantId:0}, quantity, {});
        });

        let cartListenersReady = false;
        const pendingCartUpdates = [];
        function releaseCartUpdates() {
            window.removeEventListener('pagehide', releaseCartUpdates);
            cartListenersReady = true;
            for (const update of pendingCartUpdates.splice(0)) {
                try { update(); } catch (error) { window.setTimeout(() => { throw error; }, 0); }
            }
        }
        function registerBlockPopups() {
            if (!cfg.enable_popup || cfg.cart_redirect_after_add) return;
            let intent = null;
            let confirmedIds = null;

            function remember(button, form) {
                if (!button || button.matches(':disabled,.disabled,[aria-disabled="true"]')) return;
                const parentId = Number(button.getAttribute('data-product_id') ||
                    (form && form.querySelector('[name="add-to-cart"]')?.value) || cfg.product_id);
                const variationId = Number(form && form.querySelector('[name="variation_id"]')?.value);
                intent = {button, root:form || button.closest('.product, .wc-block-product, .wc-block-grid__product') || button.parentElement,
                    ids:[variationId, parentId].filter(id => id > 0), time:Date.now()};
            }

            // Observe Woo's controls, including those inserted by Product Collection navigation.
            // Woo owns validation, the Store API request, block animations and the cart data store.
            document.addEventListener('click', function (event) {
                intent = null;
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ||
                    !(event.target instanceof Element)) return;
                const button = event.target.closest('button');
                if (!button || button.form) return;
                if (button.closest('[data-wp-interactive="woocommerce/product-button"],.wc-block-components-product-button,.wc-block-grid__product-add-to-cart')) {
                    remember(button, null);
                }
            }, true);
            document.addEventListener('submit', function (event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || !form.matches('[data-wp-on--submit],[data-wp-on-async--submit]') ||
                    !form.matches('[data-wp-interactive="woocommerce/add-to-cart-with-options"],.wp-block-woocommerce-add-to-cart-with-options')) return;
                const button = event.submitter || form.querySelector('button.single_add_to_cart_button,button[type="submit"]');
                remember(button, form);
            }, true);
            window.addEventListener('wc-blocks_store_sync_required', function (event) {
                // Recent Woo releases identify each product whose addition actually succeeded in the batch.
                if (event.detail?.type === 'from_iAPI' && Array.isArray(event.detail.quantityChanges?.productsPendingAdd)) {
                    confirmedIds = event.detail.quantityChanges.productsPendingAdd.map(Number);
                }
            });
            document.addEventListener('wc-blocks_added_to_cart', function (event) {
                if (!intent || event.detail?.preserveCartData !== true) return;
                const entry = intent;
                intent = null;
                confirmedIds = null;
                if (Date.now() - entry.time > 30000 || !entry.root.isConnected) return;
                const current = ++sequence;
                // The optional per-product signal follows the aggregate event in the same settled cycle.
                Promise.resolve().then(function () {
                    if (current !== sequence) return;
                    const productId = confirmedIds && entry.ids.find(id => confirmedIds.includes(id));
                    if (confirmedIds && entry.ids.length && !productId && !entry.root.querySelector('[name^="quantity["]')) return;
                    submittingButton = entry.button;
                    const variant = layoutVariant();
                    openPopup('', '', variant, entry.root, entry.button, false);
                    const modal = document.getElementById('custom_savings_popup');
                    const receipt = {cart_confirmation:true};
                    setState('success', '', receipt);
                    if (!cfg.block_summary_url) return;
                    $.ajax({url:cfg.block_summary_url, type:'POST',
                        data:{product_id:productId || 0, popup_variant:variant, nonce:cfg.nonce},
                        dataType:'json', timeout:8000})
                        .done(function (response) {
                            if (!modal.isConnected || current !== sequence || !response?.success) return;
                            const data = response.data;
                            setState('success', '', Object.assign({cart_confirmation:!data.product_name}, data));
                            loadPopupDetails(data.product_id, data.recommendation_token, modal);
                        });
                });
            }, true);
        }

        function registerNormalHandlers() {
            registerLoopPopup();
            registerBlockPopups();
            releaseCartUpdates();
        }
        window.addEventListener('pagehide', releaseCartUpdates);
        $(function () { window.setTimeout(registerNormalHandlers, 0); });
        $(document).on('click', '#custom_savings_popup .button_view_cart', function (e) { if ($(this).attr('aria-disabled') === 'true') return; stat('button_view_cart'); });
        $(document).on('click', '#custom_savings_popup .button_checkout', function () { if ($(this).attr('aria-disabled') === 'true') return; stat('button_checkout'); });
        $(document).on('click', '#custom_savings_popup .recommendation-click', function () { stat('recommendation_clicks'); });
    }
    if ((window.caatcCartTools || window.custom_ajax_params || {}).early_product_form) initialize();
    else $(initialize);
})(jQuery);
