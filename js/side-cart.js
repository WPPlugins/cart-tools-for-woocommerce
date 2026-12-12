/* WooCommerce side cart. Cart contents and prices always come from WooCommerce. */
(function ($) {
    'use strict';
    // Cached pages from older versions can still reference the previous script dependencies.
    const {__, sprintf} = (window.wp && window.wp.i18n) || {
        __: value => value,
        sprintf: (format, value) => format.replace('%s', () => String(value))
    };

    $(function () {
        const cfg = window.caatcSideCart;
        if (!cfg || !cfg.read_url || !cfg.change_url || document.getElementById('caatc-side-cart')) return;

        const ns = 'http://www.w3.org/2000/svg';
        const fromRoot = new URL(cfg.cart_url || '/', location.href);
        const storageKey = 'caatc-side-cart:' + fromRoot.pathname;
        const queued = new Map();
        let cart = null;
        let dirty = true;
        let revision = 0;
        let reading = null;
        let prepared = null;
        let hoverTimer = null;
        let writing = false;
        let open = false;
        let previousFocus = null;
        let ownAdd = false;
        let sendingEvents = false;
        let expectedClassicRefresh = null;
        let externalTimer = null;
        let afterReadNotice = '';
        let observedCookie = cookieHash();

        function el(tag, className, text) {
            const node = document.createElement(tag);
            if (className) node.className = 'caatc-sc-' + className;
            if (text !== undefined) node.textContent = text;
            return node;
        }
        function icon(name) {
            const svg = document.createElementNS(ns, 'svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('aria-hidden', 'true');
            svg.setAttribute('focusable', 'false');
            svg.setAttribute('fill', 'none');
            svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '1.65');
            svg.setAttribute('stroke-linecap', 'round');
            svg.setAttribute('stroke-linejoin', 'round');
            const symbols = {
                bag: 'M5 8.5h14l1.1 12H3.9l1.1-12ZM8.5 9V6a3.5 3.5 0 0 1 7 0v3',
                close: 'm6 6 12 12m0-12L6 18',
                remove: 'M4.5 7h15M9 7V4.5h6V7M7 7l.8 13h8.4L17 7M10.5 10v7m3-7v7',
                arrow: 'M4 12h15m-5.5-5.5L19 12l-5.5 5.5',
                gift: 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8H8a3 3 0 1 1 3-3l1 3Zm0 0h4a3 3 0 1 0-3-3l-1 3Z',
                minus: 'M6 12h12',
                plus: 'M6 12h12m-6-6v12'
            };
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', symbols[name]);
            svg.append(path);
            return svg;
        }
        function lighthouse() {
            const art = document.createElementNS(ns, 'svg');
            art.setAttribute('class', 'caatc-sc-beacon');
            art.setAttribute('viewBox', '0 0 106 88');
            art.setAttribute('fill', 'none');
            art.setAttribute('aria-hidden', 'true');
            art.setAttribute('focusable', 'false');
            // Static decorative paths; all merchandise and messages use textContent.
            art.innerHTML = '<path fill="#F1CB77" opacity=".2" d="M54 24 2 38l3-21 49 4zm9 0 42 9-2-18-40 6z"/><circle cx="28" cy="39" r="13" fill="#EAC783"/><path d="m47 70 6-39h13l6 39" fill="#F6EDCF"/><path d="m50 48 17-6 1 8-19 7zm-2 16 21-7 1 8-23 8z" fill="#B7614F"/><path d="M51 28h17v4H51z" fill="#CDA768"/><path d="M53 20h13v8H53z" fill="#F4D68F"/><path d="M52 20h15l-7.5-6-7.5 6Z" fill="#C98969"/><path d="M59.5 11v4m-7 6h14m-10 0v7m6-7v7m-13 2h20" stroke="#173D4B" stroke-width="1.8"/><path d="M22 72c11-4 16-3 21-6 5-3 13-3 19-1 10 2 12 6 21 8" fill="#456870"/><g stroke="#DAC696" stroke-linecap="round"><path d="M5 75c12-6 20 4 32 0s16-3 25-1 13 3 21-1 11-3 16-1"/><path d="M14 81c12-5 17 3 28 0s16-2 21-1 10 3 17 0" opacity=".65"/></g>';
            return art;
        }
        function button(className, label, glyph) {
            const b = el('button', className);
            b.type = 'button';
            b.setAttribute('aria-label', label);
            if (glyph) b.append(icon(glyph));
            return b;
        }
        function safeURL(value) {
            if (!value) return '';
            try {
                const url = new URL(value, location.href);
                return /^https?:$/.test(url.protocol) ? url.href : '';
            } catch (ignore) { return ''; }
        }
        function link(className, url, label) {
            const a = el('a', className, label);
            a.href = safeURL(url) || '#';
            return a;
        }

        const launcher = button('launcher', __('Open cart', 'cart-tools-for-woocommerce'), 'bag');
        const badge = el('span', 'badge');
        badge.hidden = true;
        launcher.append(el('span', 'launcher-label', __('Cart', 'cart-tools-for-woocommerce')), badge);
        launcher.setAttribute('aria-controls', 'caatc-side-cart');
        launcher.setAttribute('aria-haspopup', 'dialog');
        launcher.setAttribute('aria-expanded', 'false');

        const backdrop = el('div', 'backdrop');
        backdrop.hidden = true;
        const dialog = el('dialog', 'drawer');
        dialog.id = 'caatc-side-cart';
        dialog.setAttribute('aria-labelledby', 'caatc-side-cart-title');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('role', 'dialog');
        const head = el('div', 'head');
        const title = el('h2', 'title', __('Your cart', 'cart-tools-for-woocommerce'));
        title.id = 'caatc-side-cart-title';
        const closeBtn = button('close', __('Close cart', 'cart-tools-for-woocommerce'), 'close');
        const neutral = cfg.cart_skin === 'neutral';
        launcher.classList.toggle('caatc-neutral', neutral);
        dialog.classList.toggle('caatc-neutral', neutral);
        if (!neutral) head.append(lighthouse());
        head.append(title, closeBtn);
        const status = el('div', 'status');
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        const body = el('div', 'body');
        const foot = el('div', 'foot');
        const gift = el('div', 'gift');
        gift.hidden = true;
        const giftArt = el('span', 'gift-art');
        const giftImage = el('img', 'gift-image');
        giftImage.width = 36;
        giftImage.height = 36;
        giftImage.loading = 'lazy';
        giftImage.decoding = 'async';
        giftImage.hidden = true;
        giftImage.addEventListener('error', () => { giftImage.hidden = true; });
        giftArt.append(icon('gift'), giftImage);
        const giftCopy = el('div', 'gift-copy');
        const giftTitle = el('strong', 'gift-title');
        const giftDetail = el('span', 'gift-detail');
        const giftLink = el('a', 'gift-link', __('Choose a gift', 'cart-tools-for-woocommerce'));
        giftCopy.append(giftTitle, giftDetail, giftLink);
        gift.append(giftArt, giftCopy);
        const summary = el('div', 'subtotal');
        const amount = el('strong', 'amount');
        summary.append(el('span', '', __('Subtotal', 'cart-tools-for-woocommerce')), amount);
        const checkout = link('checkout', cfg.checkout_url, __('Proceed to checkout', 'cart-tools-for-woocommerce'));
        checkout.append(icon('arrow'));
        foot.append(gift, summary, checkout, link('view', cfg.cart_url, __('View cart', 'cart-tools-for-woocommerce')));
        let payments = null;
        let paymentMarkup = '';
        foot.hidden = true;
        dialog.append(head, status, body, foot);
        if (cfg.page_context !== 'cart' && cfg.page_context !== 'checkout') document.body.append(launcher);
        document.body.append(backdrop, dialog);

        let numberFormat;
        try { numberFormat = new Intl.NumberFormat(document.documentElement.lang || undefined, {maximumFractionDigits: 8}); }
        catch (ignore) { numberFormat = new Intl.NumberFormat(undefined, {maximumFractionDigits: 8}); }
        function setBadge(count) {
            const number = Number(count);
            const known = count !== null && Number.isFinite(number) && number >= 0;
            const label = known ? numberFormat.format(number) : '';
            badge.hidden = !known || number === 0;
            badge.textContent = label;
            /* translators: %s: Total number of items in the cart. */
            launcher.setAttribute('aria-label', known ? sprintf(__('Open cart (%s)', 'cart-tools-for-woocommerce'), label) : __('Open cart', 'cart-tools-for-woocommerce'));
        }
        function cookieHash() {
            try {
                const row = document.cookie.split(';').map(part => part.trim()).find(part => part.indexOf('woocommerce_cart_hash=') === 0);
                return row ? row.slice('woocommerce_cart_hash='.length) : '';
            } catch (ignore) { return ''; }
        }
        function restoreBadge() {
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey));
                setBadge(saved && saved.hash && saved.hash === cookieHash() ? saved.count : null);
            } catch (ignore) { setBadge(null); }
        }
        function rememberCount() {
            try {
                localStorage.setItem(storageKey, JSON.stringify({hash: cart.cart_hash || '', count: cart.count}));
            } catch (ignore) {}
        }
        restoreBadge();

        function message(value, error) {
            status.textContent = value || '';
            status.classList.toggle('caatc-sc-problem', Boolean(error));
        }
        function validCart(data) {
            return data && Array.isArray(data.items) && Number.isFinite(Number(data.count));
        }
        function applyCart(data) {
            if (!validCart(data)) throw new Error(__('The cart could not be read.', 'cart-tools-for-woocommerce'));
            cart = data;
            if (data.nonce) cfg.nonce = data.nonce;
            observedCookie = cookieHash();
            dirty = false;
            setBadge(data.count);
            rememberCount();
            if (open) render();
            busy();
        }
        function itemRow(item) {
            const row = el('li', 'item');
            row.dataset.key = item.key;
            const media = el('div', 'media');
            const src = safeURL(item.image);
            if (src) {
                const image = el('img');
                image.src = src;
                image.alt = '';
                image.width = 70;
                image.height = 70;
                image.loading = 'lazy';
                image.decoding = 'async';
                media.append(image);
            } else media.append(icon('bag'));

            const info = el('div', 'info');
            const itemURL = safeURL(item.url);
            const name = itemURL ? link('name', itemURL, item.name) : el('span', 'name', item.name);
            info.append(name);
            if (item.variation) info.append(el('span', 'variation', item.variation));
            if (item.stock_text) {
                const stock = el('span', 'stock', item.stock_text);
                if (item.stock_icon) stock.dataset.caatcStockIcon = item.stock_icon;
                info.append(stock);
            }
            /* translators: %s: Formatted price for one item, including the currency. */
            if (item.unit_price) info.append(el('span', 'unit', sprintf(__('%s each', 'cart-tools-for-woocommerce'), item.unit_price)));
            const lower = el('div', 'controls');
            const quantity = queued.has(item.key) ? queued.get(item.key) : Number(item.quantity);
            const removing = quantity === 0;
            if (!item.sold_individually) {
                const group = el('div', 'qty');
                /* translators: %s: Product name in the quantity decrease button label. */
                const minus = button('step', sprintf(__('Decrease quantity for %s', 'cart-tools-for-woocommerce'), item.name), 'minus');
                minus.dataset.action = 'minus';
                /* translators: %s: Product name in the quantity increase button label. */
                const plus = button('step', sprintf(__('Increase quantity for %s', 'cart-tools-for-woocommerce'), item.name), 'plus');
                plus.dataset.action = 'plus';
                const input = el('input', 'input');
                input.dataset.action = 'quantity';
                input.type = 'number';
                /* translators: %s: Product name in the quantity input label. */
                input.setAttribute('aria-label', sprintf(__('Quantity for %s', 'cart-tools-for-woocommerce'), item.name));
                input.min = String(Math.max(0, Number(item.min) || 0));
                if (maximum(item) !== Infinity) input.max = String(maximum(item));
                input.step = item.step === 'any' ? 'any' : String(step(item));
                input.inputMode = input.step === 'any' || !Number.isInteger(step(item)) || !Number.isInteger(Number(item.min)) ? 'decimal' : 'numeric';
                input.value = String(removing ? item.quantity : quantity);
                input.disabled = removing;
                minus.disabled = removing || nextQuantity(item, quantity, -1) < Number(input.min) || nextQuantity(item, quantity, -1) <= 0;
                plus.disabled = removing || nextQuantity(item, quantity, 1) > maximum(item);
                group.append(minus, input, plus);
                lower.append(group);
            } else {
                /* translators: %s: Quantity of this product. */
                lower.append(el('span', 'single', sprintf(__('Quantity: %s', 'cart-tools-for-woocommerce'), item.quantity)));
            }
            if (item.removable !== false) {
                /* translators: %s: Product name in the remove button label. */
                const remove = button('remove', sprintf(__('Remove %s', 'cart-tools-for-woocommerce'), item.name), 'remove');
                remove.dataset.action = 'remove';
                remove.disabled = removing;
                lower.append(remove);
            }
            const total = el('span', 'line-total', item.line_total);
            row.append(media, info, lower, total);
            return row;
        }
        function maximum(item) {
            return item.max == null || Number(item.max) < 0 ? Infinity : Number(item.max);
        }
        function step(item) {
            const value = Number(item.step);
            return Number.isFinite(value) && value > 0 ? value : 1;
        }
        function nextQuantity(item, value, direction) {
            return Number((value + direction * step(item)).toFixed(12));
        }
        function renderGift() {
            const hint = cart.gift_notice;
            const show = !dirty && Number(cart.count) > 0 && hint && ['locked', 'ready', 'selected'].includes(hint.state) &&
                typeof hint.label === 'string' && hint.label && typeof hint.message === 'string' && hint.message;
            const href = show && hint.state === 'ready' ? safeURL(hint.url) : '';
            if (document.activeElement === giftLink && !href) closeBtn.focus({preventScroll: true});
            gift.hidden = !show;
            giftLink.hidden = !href;
            if (href) giftLink.href = href;
            else giftLink.removeAttribute('href');
            if (!show) return;
            giftTitle.textContent = hint.state === 'selected' ? hint.message : hint.label;
            giftDetail.textContent = hint.state === 'selected' || href ? '' : hint.message;
            const src = hint.name && safeURL(hint.image);
            if (src) {
                giftImage.alt = hint.name;
                giftArt.title = hint.name;
                if (giftImage.getAttribute('src') !== src) {
                    giftImage.hidden = false;
                    giftImage.src = src;
                }
            } else {
                giftArt.removeAttribute('title');
                giftImage.hidden = true;
                giftImage.removeAttribute('src');
            }
        }
        giftLink.addEventListener('click', event => {
            if (giftLink.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const target = new URL(giftLink.href);
            if (target.origin !== location.origin || target.pathname !== location.pathname || target.search !== location.search) return;
            event.preventDefault();
            closeDrawer();
            if (target.hash !== location.hash) location.hash = target.hash;
            document.dispatchEvent(new Event('caatc:focus-gift'));
            document.dispatchEvent(new Event('bga:focus-gift'));
        });
        function renderPayments() {
            if (!open || !cart) return;
            const markup = typeof cart.payment_icons_html === 'string' ? cart.payment_icons_html : '';
            if (markup && markup !== paymentMarkup && !dirty && !writing && !queued.size) {
                if (!payments) {
                    payments = el('div', 'payments');
                    checkout.after(payments);
                }
                // The server builds this non-interactive markup from the available gateways.
                payments.innerHTML = markup;
                paymentMarkup = markup;
            }
            if (payments) payments.hidden = !markup || dirty || writing || queued.size > 0;
        }
        function render() {
            if (!cart) return;
            const active = document.activeElement;
            const oldRow = active && active.closest('.caatc-sc-item');
            const oldKey = oldRow && oldRow.dataset.key;
            const action = active && active.dataset.action;
            const position = body.scrollTop;
            body.replaceChildren();
            if (cart.items.length) {
                const list = el('ul', 'list');
                cart.items.forEach(item => list.append(itemRow(item)));
                body.append(list);
            } else if (Number(cart.count) > 0) {
                // WooCommerce extensions may hide bundled or custom cart lines.
                body.append(el('p', 'hidden-lines', __('View your cart to see all items.', 'cart-tools-for-woocommerce')));
            } else {
                const empty = el('div', 'empty');
                empty.append(icon('bag'), el('p', 'empty-title', __('Your cart is empty.', 'cart-tools-for-woocommerce')), link('shop', cfg.shop_url, __('Browse the shop', 'cart-tools-for-woocommerce')));
                body.append(empty);
            }
            amount.textContent = cart.subtotal || '';
            renderGift();
            renderPayments();
            foot.hidden = !cart.items.length && Number(cart.count) === 0;
            if (oldKey) {
                const row = Array.from(body.querySelectorAll('.caatc-sc-item')).find(node => node.dataset.key === oldKey);
                const next = row && Array.from(row.querySelectorAll('[data-action]')).find(node => node.dataset.action === action && !node.disabled);
                (next || closeBtn).focus({preventScroll: true});
            }
            body.scrollTop = position;
        }
        function busy() {
            body.setAttribute('aria-busy', writing || reading ? 'true' : 'false');
            renderPayments();
            if (dirty) {
                if (document.activeElement === giftLink) closeBtn.focus({preventScroll: true});
                gift.hidden = true;
            }
            if (dirty || writing || reading || queued.size) giftLink.setAttribute('aria-disabled', 'true');
            else giftLink.removeAttribute('aria-disabled');
        }
        async function request(url, params, method) {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const options = {method: method || 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal};
                if (options.method === 'POST') options.body = new URLSearchParams(params || {});
                const response = await fetch(url, options);
                const result = await response.json();
                if (!response.ok || !result.success) {
                    const detail = result && result.data || {};
                    const error = new Error(typeof detail.message === 'string' ? detail.message : __('The cart could not be updated.', 'cart-tools-for-woocommerce'));
                    error.code = detail.code;
                    error.status = response.status;
                    error.cart = detail.cart;
                    throw error;
                }
                return result.data;
            } finally {
                clearTimeout(timeout);
            }
        }
        function preparedRequest(hash) {
            return prepared && prepared.revision === revision && prepared.hash === hash
                && prepared.expires > Date.now() ? prepared.task : null;
        }
        function prepareRead() {
            if (open || reading || writing || queued.size || document.hidden) return;
            const hash = cookieHash();
            if ((cart && !dirty && hash === observedCookie) || preparedRequest(hash)) return;
            // Keep speculative data in this page only. The visible drawer applies it on demand.
            const entry = {revision, hash, expires: Infinity, task: request(cfg.read_url)};
            prepared = entry;
            entry.task.then(() => {
                entry.expires = Date.now() + 5000;
            }, () => {
                if (prepared === entry) prepared = null;
            });
        }
        function openingIntent(event) {
            if (!event.isTrusted || open || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
            if (event.type === 'pointerover' && event.pointerType !== 'mouse') return;
            if (event.type === 'pointerdown' && (!event.isPrimary || event.button !== 0)) return;
            // Closing restores focus programmatically. It is not another opening intent.
            if (event.type === 'focusin' && (previousFocus || (navigator.userActivation && !navigator.userActivation.hasBeenActive))) return;
            const target = event.target;
            if (!target || !target.closest) return;
            const controls = window.caatcCartTrigger;
            const trigger = launcher.contains(target) ? launcher : controls && controls.findTrigger && controls.findTrigger(target);
            if (!trigger) return;
            if (event.type === 'pointerover') {
                if (event.relatedTarget && event.relatedTarget.nodeType && trigger.contains(event.relatedTarget)) return;
                clearTimeout(hoverTimer);
                hoverTimer = setTimeout(() => {
                    if (trigger.isConnected && trigger.matches(':hover')) prepareRead();
                }, 120);
            } else {
                clearTimeout(hoverTimer);
                prepareRead();
            }
        }
        function refresh() {
            if (!open || !dirty || writing || queued.size || reading) return;
            const version = revision;
            const hash = cookieHash();
            message(afterReadNotice || __('Loading cart …', 'cart-tools-for-woocommerce'), Boolean(afterReadNotice));
            const prefetched = preparedRequest(hash);
            prepared = null;
            const task = prefetched || request(cfg.read_url);
            reading = task;
            busy();
            task.then(data => {
                if (revision !== version || writing) return;
                // A second tab may update Woo's cookie while this read is in flight.
                const currentHash = cookieHash();
                if (currentHash !== hash && data.cart_hash !== currentHash) {
                    invalidate();
                    return;
                }
                applyCart(data);
                message(afterReadNotice, Boolean(afterReadNotice));
                afterReadNotice = '';
            }).catch(() => {
                if (revision !== version || !open) return;
                if (prefetched) {
                    // A speculative request may have failed just as the customer opened.
                    // The regular open path gets one fresh attempt.
                    invalidate();
                    return;
                }
                message(__('The cart could not be loaded.', 'cart-tools-for-woocommerce') + ' ', true);
                const retry = el('button', 'retry', __('Reload', 'cart-tools-for-woocommerce'));
                retry.type = 'button';
                retry.onclick = refresh;
                status.append(retry);
            }).finally(() => {
                if (reading === task) reading = null;
                busy();
                if (version !== revision && dirty) refresh();
            });
        }
        function invalidate() {
            dirty = true;
            revision++;
            if (!open) setBadge(null);
            refresh();
        }
        function openDrawer(trigger) {
            // Checkout and cart blocks can change the address or shipping method without changing the cart hash.
            const recheckMethods = !open && cfg.page_context !== 'shop' && cart && typeof cart.payment_icons_html === 'string';
            if (!dirty && cart && (recheckMethods || cookieHash() !== observedCookie)) {
                dirty = true;
                revision++;
            }
            if (!open) {
                previousFocus = trigger || document.activeElement;
                open = true;
                launcher.setAttribute('aria-expanded', 'true');
                if (trigger && trigger.getAttribute('aria-controls') === dialog.id) trigger.setAttribute('aria-expanded', 'true');
                if (typeof dialog.showModal === 'function') dialog.showModal();
                else { dialog.setAttribute('open', ''); backdrop.hidden = false; }
                document.documentElement.classList.add('caatc-sc-open');
                if (cart) render();
                closeBtn.focus({preventScroll: true});
            }
            refresh();
        }
        function fallbackFocus() {
            const candidates = document.querySelectorAll('[data-caatc-open-cart], #mini-cart .cart-head, .porto-mini-cart .cart-head, .wc-block-mini-cart__button, #mini-cart a[href], .header-cart-link, .caatc-sc-launcher');
            return Array.from(candidates).find(node => node.getClientRects().length && !node.closest('[hidden], [inert]')) ||
                (launcher.isConnected ? launcher : document.body);
        }
        function closeDrawer() {
            if (!open) return;
            open = false;
            if (typeof dialog.close === 'function' && dialog.open) dialog.close();
            dialog.removeAttribute('open');
            backdrop.hidden = true;
            document.documentElement.classList.remove('caatc-sc-open');
            launcher.setAttribute('aria-expanded', 'false');
            if (previousFocus && previousFocus.getAttribute('aria-controls') === dialog.id) previousFocus.setAttribute('aria-expanded', 'false');
            const focus = previousFocus && previousFocus.isConnected && previousFocus !== document.body ? previousFocus : fallbackFocus();
            focus.focus({preventScroll: true});
            if (document.activeElement !== focus) fallbackFocus().focus({preventScroll: true});
            previousFocus = null;
        }
        document.addEventListener('caatc:open-side-cart', event => {
            const trigger = event.detail && event.detail.trigger;
            if (!trigger || trigger.nodeType !== 1) return;
            openDrawer(trigger.isConnected ? trigger : fallbackFocus());
            event.preventDefault();
        });
        document.dispatchEvent(new CustomEvent('caatc:side-cart-ready'));
        document.addEventListener('pointerover', openingIntent, {passive:true});
        document.addEventListener('pointerdown', openingIntent, {capture:true, passive:true});
        document.addEventListener('focusin', openingIntent);
        window.addEventListener('pagehide', () => { clearTimeout(hoverTimer); prepared = null; });
        launcher.onclick = () => openDrawer(launcher);
        closeBtn.onclick = closeDrawer;
        backdrop.onclick = closeDrawer;
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX >= bounds.right || event.clientY < bounds.top || event.clientY >= bounds.bottom) closeDrawer();
        });
        dialog.addEventListener('cancel', event => { event.preventDefault(); closeDrawer(); });
        document.addEventListener('keydown', event => {
            if (!open) return;
            if (event.key === 'Escape') { event.preventDefault(); closeDrawer(); return; }
            if (event.key !== 'Tab') return;
            const focusable = Array.from(dialog.querySelectorAll('a[href], button:enabled, input:enabled')).filter(node => !node.closest('[hidden]'));
            if (!focusable.length) return;
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
                event.preventDefault(); first.focus();
            }
        });
        dialog.addEventListener('focusout', () => {
            if (!open || typeof dialog.showModal === 'function') return;
            setTimeout(() => { if (open && !dialog.contains(document.activeElement)) closeBtn.focus(); }, 0);
        });

        function identify(target) {
            const row = target.closest('.caatc-sc-item');
            return row && cart && cart.items.find(item => item.key === row.dataset.key);
        }
        function enqueue(item, value) {
            if (dirty && !writing) { refresh(); return; }
            if (value === Number(item.quantity) && !writing && !queued.has(item.key)) return;
            queued.set(item.key, value);
            render();
            drain();
        }
        function commitInput(input) {
            const item = identify(input);
            if (!item) return;
            const number = input.valueAsNumber;
            if (!input.checkValidity() || !Number.isFinite(number) || number <= 0) {
                input.value = String(queued.has(item.key) ? queued.get(item.key) : item.quantity);
                message(__('Choose an allowed quantity for this item.', 'cart-tools-for-woocommerce'), true);
                return;
            }
            enqueue(item, number);
        }
        body.addEventListener('change', event => {
            if (event.target.dataset.action === 'quantity') commitInput(event.target);
        });
        body.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.dataset.action === 'quantity') {
                event.preventDefault(); commitInput(event.target);
            }
        });
        body.addEventListener('click', event => {
            const control = event.target.closest('button[data-action]');
            if (!control) return;
            const item = identify(control);
            if (!item) return;
            if (control.dataset.action === 'remove') { enqueue(item, 0); return; }
            const value = queued.has(item.key) ? queued.get(item.key) : Number(item.quantity);
            const quantity = nextQuantity(item, value, control.dataset.action === 'plus' ? 1 : -1);
            if (quantity > 0 && quantity >= Number(item.min || 0) && quantity <= maximum(item)) enqueue(item, quantity);
        });
        function blockHeader() {
            return Boolean(document.querySelector('.wc-block-mini-cart, .wp-block-woocommerce-mini-cart, [data-wp-interactive="woocommerce/mini-cart"]'));
        }
        function requestFragmentMode() {
            return blockHeader() && !window.wc_cart_fragments_params
                && !document.querySelector('.widget_shopping_cart, .widget_shopping_cart_content, .woocommerce-mini-cart, .porto-mini-cart, #mini-cart') ? 'block' : 'classic';
        }
        function persistFragments(fragments, hash) {
            const params = window.wc_cart_fragments_params;
            if (!params || !params.fragment_name || !params.cart_hash_key) return;
            try {
                sessionStorage.setItem(params.fragment_name, JSON.stringify(fragments));
                sessionStorage.setItem(params.cart_hash_key, hash || '');
                localStorage.setItem(params.cart_hash_key, hash || '');
                if (hash && !sessionStorage.getItem('wc_cart_created')) sessionStorage.setItem('wc_cart_created', String(Date.now()));
            } catch (ignore) {}
        }
        function updateConsumers(data, quantity, original) {
            const fragments = data.fragments;
            const removed = quantity === 0;
            const coreHandlesRemoval = Boolean(window.wc_add_to_cart_params);
            sendingEvents = true;
            try {
                if (fragments && (!removed || !coreHandlesRemoval)) {
                    Object.entries(fragments).forEach(([selector, html]) => {
                        try { $(selector).replaceWith(html); } catch (ignore) {}
                    });
                    persistFragments(fragments, data.cart_hash);
                    $(document.body).trigger('wc_fragments_loaded');
                }
                const name = quantity > original ? 'wc-blocks_added_to_cart' : 'wc-blocks_removed_from_cart';
                let translated = false, bubbled = false;
                function mark(event) { translated = true; if (event.bubbles) bubbled = true; }
                if (removed) {
                    document.body.addEventListener(name, mark, true);
                    try { $(document.body).trigger('removed_from_cart', [fragments || {}, data.cart_hash]); }
                    finally { document.body.removeEventListener(name, mark, true); }
                }
                // Quantities change the number of units; do not emit jQuery add/conversion events.
                const blockPage = (cfg.page_context === 'cart' || cfg.page_context === 'checkout') &&
                    document.querySelector('.wp-block-woocommerce-cart, .wc-block-cart, .wp-block-woocommerce-checkout, .wc-block-checkout, [data-block-name="woocommerce/cart"], [data-block-name="woocommerce/checkout"]');
                if ((blockHeader() || blockPage || window.wcBlocksStoreCartListeners) && !bubbled) {
                    if (!translated || document.querySelector('[data-wp-on-document--wc-blocks_removed_from_cart]')) {
                        (translated ? document : document.body).dispatchEvent(new CustomEvent(name, {
                            bubbles: true, detail: {preserveCartData: false}
                        }));
                    }
                }
                if (!blockPage && cfg.page_context === 'cart' && document.querySelector('form.woocommerce-cart-form')) {
                    expectedClassicRefresh = data.cart_hash;
                    $(document).trigger('wc_update_cart');
                } else if (!blockPage && cfg.page_context === 'checkout' && document.querySelector('form.checkout')) {
                    $(document.body).trigger('update_checkout');
                }
            } finally { sendingEvents = false; }
        }
        async function change(item, quantity) {
            const params = {key: item.key, quantity, base_quantity: item.quantity, fragment_mode: requestFragmentMode(), nonce: cfg.nonce || ''};
            try { return await request(cfg.change_url, params); }
            catch (error) {
                if (error.status !== 403 || error.code !== 'expired_nonce' || !cfg.nonce_url) throw error;
                const fresh = await request(cfg.nonce_url, {}, 'GET');
                if (!fresh || !fresh.nonce) throw error;
                cfg.nonce = params.nonce = fresh.nonce;
                // The server rejected the old nonce before performing the change.
                return request(cfg.change_url, params);
            }
        }
        async function drain() {
            if (writing || !queued.size) return;
            writing = true;
            revision++;
            const start = revision;
            const [key, quantity] = queued.entries().next().value;
            const item = cart.items.find(row => row.key === key);
            message(quantity === 0 ? __('Removing item …', 'cart-tools-for-woocommerce') : __('Updating quantity …', 'cart-tools-for-woocommerce'));
            busy();
            try {
                if (!item || Number(item.quantity) === quantity) { queued.delete(key); return; }
                const run = () => change(item, quantity);
                const result = navigator.locks && window.isSecureContext ? await navigator.locks.request('caatc-cart', run) : await run();
                if (queued.get(key) === quantity) queued.delete(key);
                applyCart(result);
                message(quantity === 0 ? __('Item removed.', 'cart-tools-for-woocommerce') : __('Quantity updated.', 'cart-tools-for-woocommerce'));
                updateConsumers(result, quantity, Number(item.quantity));
                if (revision !== start) dirty = true;
            } catch (error) {
                queued.clear();
                if (validCart(error.cart)) {
                    applyCart(error.cart);
                    message(error.message || __('The cart has changed.', 'cart-tools-for-woocommerce'), true);
                } else {
                    dirty = true;
                    afterReadNotice = error.code ? error.message : __('No confirmation was received. Please check the current quantity.', 'cart-tools-for-woocommerce');
                    message(afterReadNotice, true);
                    if (cart && open) render();
                }
            } finally {
                writing = false;
                busy();
                if (queued.size) drain();
                else if (dirty) refresh();
            }
        }
        document.addEventListener('caatc:cart-added', event => {
            const detail = event.detail || {};
            revision++;
            ownAdd = true;
            queueMicrotask(() => { ownAdd = false; });
            clearTimeout(externalTimer);
            afterReadNotice = '';
            if (validCart(detail.cart)) {
                applyCart(detail.cart);
                if (open) message(__('Added to cart.', 'cart-tools-for-woocommerce'));
            } else {
                dirty = true;
                const count = detail.count == null ? null : Number(detail.count);
                setBadge(count);
                if (Number.isFinite(count) && typeof detail.hash === 'string') {
                    try { localStorage.setItem(storageKey, JSON.stringify({hash: detail.hash, count: count})); } catch (ignore) {}
                }
                refresh();
            }
        });
        function externalChanged() {
            if (ownAdd || sendingEvents) return;
            clearTimeout(externalTimer);
            externalTimer = setTimeout(() => {
                invalidate();
                if (!open) restoreBadge();
            }, 0);
        }
        $(document.body).on('added_to_cart.caatcSideCart removed_from_cart.caatcSideCart', externalChanged);
        $(document.body).on('updated_checkout.caatcSideCart updated_shipping_method.caatcSideCart', () => {
            if (cart && typeof cart.payment_icons_html === 'string') externalChanged();
        });
        $(document.body).on('updated_wc_div.caatcSideCart', () => {
            const expected = expectedClassicRefresh;
            expectedClassicRefresh = null;
            if (cart && !dirty && expected === cart.cart_hash && observedCookie === cookieHash()) return;
            externalChanged();
        });
        $(document.body).on('wc_fragments_refreshed.caatcSideCart', () => {
            if (!cart || dirty || cookieHash() !== cart.cart_hash) externalChanged();
        });
        document.body.addEventListener('wc-blocks_added_to_cart', externalChanged);
        document.body.addEventListener('wc-blocks_removed_from_cart', externalChanged);
        window.addEventListener('storage', event => {
            if (event.key === storageKey || (window.wc_cart_fragments_params && event.key === window.wc_cart_fragments_params.cart_hash_key)) {
                externalChanged();
            }
        });
        window.addEventListener('pageshow', event => { if (event.persisted) { invalidate(); if (!open) restoreBadge(); } });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && cart && cookieHash() !== observedCookie) {
                invalidate();
                if (!open) restoreBadge();
            }
        });
    });
})(jQuery);
