(function () {
    'use strict';

    const badgeSelector = '.caatc-delivery[data-caatc-width="controls"]';
    const formSelector = 'form.cart, form.wc-block-add-to-cart-with-options, form.wp-block-woocommerce-add-to-cart-with-options';
    const scopes = '.summary, .product, .wp-block-woocommerce-single-product';
    const buttons = '.single_add_to_cart_button, .wc-block-components-product-button__button, [type="submit"][name="add-to-cart"]';
    const quantities = 'input.qty:not([type="hidden"]), input[name="quantity"]:not([type="hidden"]), select[name="quantity"]';

    function ownerForm(badge) {
        const id = badge.dataset.productId;
        function matchingForm(form) {
            if (!form || !form.matches(formSelector)) return false;
            const field = form.querySelector('[name="product_id"]') || form.querySelector('[name="add-to-cart"]');
            const productId = form.dataset.product_id || (field && field.value);
            return !productId || productId === id;
        }
        const enclosing = badge.closest(formSelector);
        if (enclosing) return matchingForm(enclosing) ? enclosing : null;

        const adjacent = badge.dataset.position === 'before' ? badge.nextElementSibling : badge.previousElementSibling;
        if (matchingForm(adjacent)) return adjacent;

        const scope = badge.closest(scopes);
        const container = scope || badge.parentElement;
        if (!container || container === document.body) return null;
        const candidates = Array.from(container.querySelectorAll(formSelector)).filter(form =>
            form.closest(scopes) === scope && matchingForm(form)
        );
        return candidates.length === 1 ? candidates[0] : null;
    }

    function visibleBox(element) {
        if (!element) return null;
        const rect = element.getBoundingClientRect();
        return rect.width > 0 && rect.height > 0 && getComputedStyle(element).visibility === 'visible' ? rect : null;
    }

    function setLength(badge, name, pixels) {
        const value = pixels === null ? '' : (Math.round(pixels * 100) / 100) + 'px';
        if (badge.style.getPropertyValue(name) !== value) badge.style.setProperty(name, value);
    }

    function alignBadge(badge) {
        const form = ownerForm(badge);
        if (!form) return;
        let pending = false;
        const observed = new Set();
        const observer = window.ResizeObserver ? new ResizeObserver(schedule) : null;

        function observe(elements) {
            if (!observer) return;
            for (const element of observed) {
                if (!elements.includes(element)) {
                    observer.unobserve(element);
                    observed.delete(element);
                }
            }
            for (const element of elements) {
                if (element && !observed.has(element)) {
                    observer.observe(element);
                    observed.add(element);
                }
            }
        }

        function schedule() {
            if (pending) return;
            pending = true;
            requestAnimationFrame(measure);
        }

        function measure() {
            pending = false;
            if (!badge.isConnected) return;

            const row = badge.closest('.caatc-delivery-row');
            const group = row && row.parentElement;
            function firstVisible(container, selector) {
                return container && Array.from(container.querySelectorAll(selector)).find(el => el.closest('form') === form && visibleBox(el));
            }
            const button = firstVisible(group, buttons) || firstVisible(form, buttons);
            const input = firstVisible(group, quantities) || firstVisible(form, quantities);
            const quantity = input && (input.closest('.quantity, .wc-block-components-quantity-selector, .wc-block-add-to-cart-with-options__quantity-selector') || input);
            let parent = badge.parentElement;
            if (row === parent && !row.getClientRects().length) parent = group;
            while (parent && getComputedStyle(parent).display === 'contents') parent = parent.parentElement;
            observe([row, parent, form, button, quantity]);

            let width = null;
            let offset = null;
            const buttonBox = visibleBox(button);
            if (buttonBox && parent && parent.clientWidth) {
                const parentStyle = getComputedStyle(parent);
                const leftEdge = parent.getBoundingClientRect().left + parent.clientLeft;
                const contentLeft = leftEdge + parseFloat(parentStyle.paddingLeft);
                const contentRight = leftEdge + parent.clientWidth - parseFloat(parentStyle.paddingRight);
                const quantityBox = visibleBox(quantity) || visibleBox(input);
                const left = Math.max(contentLeft, quantityBox ? Math.min(buttonBox.left, quantityBox.left) : buttonBox.left);
                const right = Math.min(contentRight, quantityBox ? Math.max(buttonBox.right, quantityBox.right) : buttonBox.right);
                if (right > left) {
                    width = right - left;
                    offset = getComputedStyle(badge).direction === 'rtl' ? contentRight - right : left - contentLeft;
                }
            }
            setLength(badge, '--caatc-delivery-width', width);
            setLength(badge, '--caatc-delivery-offset', offset);
        }

        // A variation can reveal the row or replace the purchase controls.
        // Ignore our style writes and the notice's text updates.
        const changes = new MutationObserver(records => {
            if (records.some(record => !badge.contains(record.target) ||
                (record.target === badge && record.attributeName === 'hidden'))) schedule();
        });
        changes.observe(form, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'type'] });
        form.addEventListener('change', schedule);
        window.addEventListener('resize', schedule, { passive: true });
        if (document.fonts) document.fonts.ready.then(schedule);
        measure();
    }

    function initialize() {
        document.querySelectorAll(badgeSelector).forEach(alignBadge);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
}());
