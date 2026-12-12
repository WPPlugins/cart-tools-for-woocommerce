(function ($) {
    'use strict';

    const formSelector = 'form.variations_form';
    const initialized = new WeakSet();
    const touched = new WeakSet();
    const unavailable = new WeakMap();

    // Capture intent before a swatch plugin turns a click into synthetic changes.
    for (const eventName of ['pointerdown', 'keydown', 'change']) {
        document.addEventListener(eventName, function (event) {
            const form = event.target.closest && event.target.closest(formSelector);
            if (form && event.isTrusted && event.target.closest('.variations, .woovr-variations, .reset_variations')) touched.add(form);
        }, true);
    }

    function initialize(form) {
        const marker = form.querySelector('.caatc-variation-config');
        if (!marker || initialized.has(form) || touched.has(form)) return;
        initialized.add(form);
        const defaults = JSON.parse(marker.dataset.attributes);
        const selects = Array.from(form.querySelectorAll('select[name^="attribute_"]'));
        if (!selects.length || !selects.every(select => select.value || Array.from(select.options).some(option =>
            !option.disabled && option.value === defaults[select.name]))) return;
        let changed = false;
        for (const select of selects) {
            if (!select.value) {
                select.value = defaults[select.name];
                changed = true;
            }
        }
        // WC already checks complete server-rendered values during initialization.
        if (changed) $(selects[selects.length - 1]).trigger('change');
    }

    $(document).on('wc_variation_form.caatc', formSelector, function () { initialize(this); });
    $(function () { document.querySelectorAll(formSelector).forEach(initialize); });

    function stock(form, variation) {
        const cfg = form.querySelector('.caatc-variation-config');
        if (!cfg || !cfg.dataset.stock) return;
        const button = form.querySelector('.single_add_to_cart_button');
        const id = form.getAttribute('data-product_id');
        const scopeSelector = '.product, .wp-block-woocommerce-single-product';
        const scope = form.closest(scopeSelector);
        const statuses = Array.from(document.querySelectorAll('.caatc-stock-status')).filter(el => {
            if (el.dataset.productId !== id) return false;
            const owner = el.closest(scopeSelector);
            return !scope || !owner || owner === scope;
        });
        const enabled = variation && variation.is_in_stock && variation.is_purchasable && variation.variation_is_visible;
        let label = '';
        let kind = variation && variation.caatc_stock_icon;
        if (variation && typeof variation.caatc_stock_message === 'string' && variation.caatc_stock_message !== '') {
            label = variation.caatc_stock_message;
        } else if (variation) {
            const template = document.createElement('div');
            template.innerHTML = variation.availability_html || '';
            label = template.textContent.trim() || (enabled ? cfg.dataset.inStockLabel : cfg.dataset.outOfStockLabel);
            if (!kind && template.querySelector('.available-on-backorder')) kind = 'backorder';
        }
        if (!variation && cfg.dataset.soldOut === '1') {
            label = cfg.dataset.resetLabel || cfg.dataset.outOfStockLabel;
            kind = cfg.dataset.resetIcon || 'out';
        }
        // Mark only the actual status. Preserve an icon already supplied in the label.
        if (label && !kind) kind = variation && typeof variation.is_in_stock === 'boolean' ? (variation.is_in_stock ? 'available' : 'out') : 'info';
        if (/(?:^\s*[\p{So}\p{Sk}]|[\u{1F000}-\u{1FAFF}\u2600-\u27BF]|[0-9#*]\uFE0F?\u20E3)/u.test(label)) kind = '';
        for (const el of statuses) {
            el.hidden = !label;
            const paragraph = el.querySelector('p');
            paragraph.textContent = label;
            if (label && kind) paragraph.dataset.caatcStockIcon = kind;
            else delete paragraph.dataset.caatcStockIcon;
        }
        if (!button) return;
        if (!unavailable.has(button)) unavailable.set(button, button.textContent);
        const soldOut = variation ? !enabled : cfg.dataset.soldOut === '1';
        button.hidden = Boolean(soldOut && cfg.dataset.stock === 'hide');
        if (soldOut) {
            if (!button.disabled) { button.disabled = true; button.dataset.caatcDisabled = '1'; }
        } else if (button.dataset.caatcDisabled) {
            button.disabled = false;
            delete button.dataset.caatcDisabled;
        }
        button.textContent = soldOut ? cfg.dataset.unavailable : (enabled ? cfg.dataset.available : unavailable.get(button));
        // WooCommerce owns availability classes and variation_id, AJAX owns its submit lock.
    }
    $(document).on('found_variation.caatc', formSelector, function (_, variation) { stock(this, variation); });
    $(document).on('reset_data.caatc hide_variation.caatc', formSelector, function () { stock(this, null); });
}(jQuery));
