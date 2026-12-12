(function ($) {
    'use strict';

    const forms = 'form.variations_form';
    const badges = '.caatc-delivery[data-product-id]';
    const productScopes = '.summary, .product';

    function findBadge(form) {
        const id = form.getAttribute('data-product_id');
        if (!id || !form.parentElement) return null;

        const matches = element => element && element.matches(badges) && element.dataset.productId === id &&
            !element.hasAttribute('data-wp-bind--hidden');
        const contained = Array.from(form.querySelectorAll(badges)).find(el => matches(el) && el.closest('form') === form);
        if (contained) return contained;
        const before = form.previousElementSibling;
        const after = form.nextElementSibling;
        if (matches(before) && before.dataset.position === 'before') return before;
        if (matches(after) && after.dataset.position === 'after') return after;

        // Some themes wrap only the form. Avoid changing another copy of the
        // same product, for example in a sticky cart or a nested quick view.
        const scope = form.closest(productScopes);
        function uniqueMatch(container, candidates) {
            const found = Array.from(candidates).filter(el => matches(el) && !el.closest('form') && el.closest(productScopes) === scope);
            if (found.length !== 1) return null;
            const ambiguous = Array.from(container.querySelectorAll(forms)).some(el =>
                el !== form && el.getAttribute('data-product_id') === id && el.closest(productScopes) === scope
            );
            return ambiguous ? null : found[0];
        }
        const parent = form.parentElement;
        return uniqueMatch(parent, parent.children) || (scope && uniqueMatch(scope, scope.querySelectorAll(badges)));
    }

    function updateDelivery(form, variation) {
        const badge = findBadge(form);
        if (!badge) return;
        const available = variation && variation.variation_is_active && variation.variation_is_visible &&
            variation.is_purchasable && variation.is_in_stock;
        // An AJAX response can still arrive after the customer clears a choice.
        const currentSelection = available && Array.from(form.querySelectorAll('.variations select')).every(function (select) {
            const expected = variation.attributes && variation.attributes[select.name];
            return select.value !== '' && (!expected || expected === select.value);
        });
        const text = currentSelection && typeof variation.caatc_delivery_text === 'string' ? variation.caatc_delivery_text : '';
        badge.querySelector('.caatc-delivery__time').textContent = text;
        badge.hidden = !text;
    }

    $(document).on('found_variation.caatcDelivery', forms, function (event, variation) {
        updateDelivery(this, variation);
    });
    $(document).on('reset_data.caatcDelivery hide_variation.caatcDelivery', forms, function () {
        updateDelivery(this, null);
    });
    // WC clears this input before starting an asynchronous lookup. Hide the old
    // promise immediately, even if the network fails to return a new variation.
    $(document).on('change.caatcDelivery', forms + ' input[name="variation_id"]', function () {
        if (!Number(this.value)) updateDelivery(this.form, null);
    });
}(jQuery));
