(function ($) {
    'use strict';
    $(function () {
        const form = document.querySelector('form.checkout');
        if (!form) return;
        function trimOptionalTriggers() {
            for (const name of ['order_comments', 'billing_first_name', 'billing_last_name']) {
                const field = form.querySelector('#' + name + '_field');
                if (field && !field.classList.contains('address-field')) field.classList.remove('update_totals_on_change');
            }
        }
        trimOptionalTriggers();
        $(document.body).on('updated_checkout.caatc', trimOptionalTriggers);
    });
}(jQuery));
