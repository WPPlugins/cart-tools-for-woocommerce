jQuery(function ($) {
    'use strict';
    const panel = $('#tab-content');
    let loading;
    function loadTab(tab, reset, days) {
        if (loading) loading.abort();
        panel.attr('aria-busy', 'true').empty();
        loading = $.post(caatcAdminSettings.ajax_url, {
            action:'caatc_load_tab', tab:tab, reset_stats:reset ? '1' : '0', days:days || 0, _ajax_nonce:caatcAdminSettings.ajax_nonce
        }).done(html => panel.html(html)).fail(function (_, status) {
            if (status !== 'abort') panel.text(wp.i18n.__( 'Could not load settings.', 'cart-tools-for-woocommerce' ));
        }).always(() => panel.removeAttr('aria-busy'));
    }
    panel.on('change', '#caatc-stat-days', function () { loadTab('statistics', false, this.value); });
    panel.on('click', '#reset-stats', function (event) {
        event.preventDefault();
        if (window.confirm(wp.i18n.__( 'Reset all statistics?', 'cart-tools-for-woocommerce' ))) loadTab('statistics', true);
    });
    panel.on('click', '#caatc-add-stock-rule', function () {
        const template = panel.find('#caatc-stock-row')[0];
        const row = template.content.querySelector('tr').cloneNode(true);
        panel.find('#caatc-stock-rules').append(row);
        row.querySelector('input').focus();
    });
    panel.on('click', '.caatc-remove-stock-rule', function () {
        const row = this.closest('tr');
        const nextFocus = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        (nextFocus ? nextFocus.querySelector('input') : panel.find('#caatc-add-stock-rule')[0]).focus();
        panel.find('.caatc-stock-max').each(function () { this.setCustomValidity(''); });
    });
    panel.on('input', '.caatc-stock-max, .caatc-stock-text', function () {
        panel.find('#caatc-stock-rules input').each(function () { this.setCustomValidity(''); });
    });
    function prepareStockForm(form) {
        const rules = [];
        const maxima = new Set();
        for (const row of form.querySelectorAll('#caatc-stock-rules tr')) {
            const max = row.querySelector('.caatc-stock-max');
            const text = row.querySelector('.caatc-stock-text');
            const value = max.value.trim().replace(/^0+(?=\d)/, '');
            if (!/^\d+$/.test(value)) max.setCustomValidity(wp.i18n.__( 'Enter a whole number of zero or greater.', 'cart-tools-for-woocommerce' ));
            else if (maxima.has(value)) max.setCustomValidity(wp.i18n.__( 'This upper limit is already in use.', 'cart-tools-for-woocommerce' ));
            else max.setCustomValidity('');
            text.setCustomValidity(text.value.trim() ? '' : wp.i18n.__( 'Enter the text to display.', 'cart-tools-for-woocommerce' ));
            maxima.add(value);
            rules.push({max:value, text:text.value.trim()});
        }
        if (!form.reportValidity()) return false;
        form.elements.caatc_stock_rows.value = JSON.stringify(rules);
        form.elements.caatc_popup_complete.value = '1';
        return true;
    }
    function showSaveError(form, data) {
        let message = form.find('.caatc-save-error');
        if (!message.length) message = $('<p>', {class:'caatc-save-error notice notice-error', role:'alert'}).insertBefore(form.find('#save-settings').parent());
        message.text(data && data.message ? data.message : wp.i18n.__( 'Could not save settings.', 'cart-tools-for-woocommerce' )).prop('hidden', false);
    }
    panel.on('submit', '#settings-form', function (event) {
        event.preventDefault();
        const form = $(this);
        const button = form.find('#save-settings');
        if (!button.length || button.prop('disabled')) return;
        form.find('.caatc-save-error').prop('hidden', true);
        if (this.elements.caatc_popup_editor && !prepareStockForm(this)) return;
        const data = form.serialize();
        button.prop('disabled', true);
        $.post(caatcAdminSettings.ajax_url, {action:'caatc_save_settings', data:data, _ajax_nonce:caatcAdminSettings.ajax_nonce})
            .done(function (response) {
                if (response.success) {
                    if (response.data && response.data.designer_revision) {
                        form.find('[name="caatc_designer_revision"]').val(response.data.designer_revision);
                    }
                    window.alert(wp.i18n.__( 'Settings saved.', 'cart-tools-for-woocommerce' ));
                }
                else showSaveError(form, response.data);
            })
            .fail(xhr => showSaveError(form, xhr.responseJSON && xhr.responseJSON.data))
            .always(() => button.prop('disabled', false));
    });
});
