/* Claim cart controls before delegated theme handlers, including replacement headers. */
(function () {
    'use strict';
    const cfg = window.caatcCartTrigger;
    if (!cfg || !cfg.cart_url || cfg.listening) return;
    cfg.listening = true;
    document.documentElement.classList.add('caatc-cart-trigger-active');
    if (cfg.is_porto) document.documentElement.classList.add('caatc-porto-cart');

    const cartURL = new URL(cfg.cart_url, location.href);
    const checkoutURL = cfg.checkout_url ? new URL(cfg.checkout_url, location.href) : null;
    const control = 'a,button,[role="button"],[role="link"]';
    const portoHead = '#mini-cart .cart-head, .porto-mini-cart .cart-head';
    const excluded = [
        '#caatc-side-cart', '.caatc-sc-launcher', '#custom_savings_popup', '#wpadminbar',
        '.widget_shopping_cart_content', '.woocommerce-mini-cart', '.cart-popup', '.minicart-content',
        '.wd-dropdown-cart', '.elementor-menu-cart__main', '.wc-block-mini-cart__drawer', '#cfw-side-cart',
        '.add_to_cart_button', '.single_add_to_cart_button', '.ajax_add_to_cart', 'form.cart',
        '.added_to_cart', '.checkout', '.checkout-button', 'form.checkout', '.wc-block-checkout',
        '.remove_from_cart_button', 'a.remove', 'input', 'select', 'textarea',
        '[contenteditable]:not([contenteditable="false"])'
    ].join(',');
    const known = [
        '[data-caatc-open-cart]', '.wc-block-mini-cart__button', '.wcmenucart-contents',
        '.header-cart-link', '.elementor-menu-cart__toggle_button', '#elementor-menu-cart__toggle_button',
        '.elementor-menu-cart__toggle > a', '.wd-header-cart > a', '.ast-site-header-cart .cart-container',
        ...(cfg.is_porto ? ['#mini-cart .cart-head', '#mini-cart .minicart-icon', '#mini-cart .minicart-arrow',
        '#mini-cart .cart-icon', '#mini-cart .cart-items', '#mini-cart .cart-subtotal', '#mini-cart > a',
        '.porto-mini-cart .cart-head', '.porto-mini-cart .minicart-icon'] : []),
        '.cfw-side-cart-open-trigger', '#cfw-side-cart-floating-button'
    ].join(',');
    const header = 'header,[role="banner"],#header,#masthead,.site-header,.header-wrapper,[data-elementor-type="header"],' +
        '.main-navigation,.mobile-menu,.mobile-sidebar,#mobile-menu,.wp-block-navigation__responsive-container';
    let custom = typeof cfg.selectors === 'string' ? cfg.selectors.trim() : '';
    if (custom) {
        try { document.documentElement.matches(custom); } catch (ignore) { custom = ''; }
    }
    let pending = null;
    let timer = null;

    function preparePortoHead(node) {
        if (node.closest('a,button') || node.querySelector(control)) return;
        if (!node.hasAttribute('role')) node.setAttribute('role', 'button');
        if (!node.hasAttribute('tabindex')) node.tabIndex = 0;
        if (!node.hasAttribute('aria-label') && !node.hasAttribute('aria-labelledby')) node.setAttribute('aria-label', cfg.open_label);
        node.setAttribute('aria-controls', 'caatc-side-cart');
        node.setAttribute('aria-haspopup', 'dialog');
        if (!node.hasAttribute('aria-expanded')) node.setAttribute('aria-expanded', 'false');
    }
    function prepareNewHeaders(node) {
        if (node.nodeType !== 1) return;
        if (node.classList.contains('cart-head') && node.matches(portoHead)) preparePortoHead(node);
        for (const head of node.getElementsByClassName('cart-head')) {
            if (head.matches(portoHead)) preparePortoHead(head);
        }
    }
    function watchHeaders() {
        document.querySelectorAll(portoHead).forEach(preparePortoHead);
        // Sticky/mobile headers and Woo fragments may replace the original trigger.
        // Only inspect newly inserted elements; attribute and text changes are ignored.
        new MutationObserver(records => {
            for (const record of records) {
                if (record.target.closest && record.target.closest('#caatc-side-cart, #custom_savings_popup')) continue;
                record.addedNodes.forEach(prepareNewHeaders);
            }
        }).observe(document.body, {childList:true, subtree:true});
    }
    if (cfg.is_porto) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchHeaders, {once:true});
        else watchHeaders();
    }

    function sameURL(link, expected) {
        if (!expected || link.origin !== expected.origin) return false;
        const path = url => url.pathname.replace(/\/+$/, '') || '/';
        return path(link) === path(expected) && link.search === expected.search;
    }
    function findTrigger(target) {
        if (!target || !target.closest || target.closest(excluded)) return null;
        const anchor = target.closest('a');
        if (anchor && (anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self'))) return null;
        const href = anchor && anchor.getAttribute('href');
        let isCart = false;
        if (href && href[0] !== '#' && !/^javascript:\s*(?:void\s*\(\s*0\s*\)|;?)\s*;?$/i.test(href)) {
            let url;
            try { url = new URL(href, location.href); } catch (ignore) { return null; }
            isCart = sameURL(url, cartURL);
            if (!isCart || sameURL(url, checkoutURL)) return null;
        }
        const marker = target.closest(known) || (custom && target.closest(custom));
        const porto = cfg.is_porto && target.closest(portoHead);
        if (porto && !porto.hasAttribute('aria-controls')) preparePortoHead(porto);
        const interactive = target.closest(control);
        if ((interactive && interactive.matches(':disabled,[aria-disabled="true"]')) ||
            (marker && marker.matches(':disabled,[aria-disabled="true"]'))) return null;
        if (marker) {
            // A block explicitly configured to navigate to checkout renders role="link".
            if (marker.matches('button.wc-block-mini-cart__button[role="link"]')) return null;
            return interactive && (marker.contains(interactive) || interactive.contains(marker)) ? interactive : marker;
        }
        const section = target.closest(header);
        return isCart && section && !section.closest('main,article,footer,.entry-content') ? anchor : null;
    }
    function requestOpen(trigger) {
        return !document.dispatchEvent(new CustomEvent('caatc:open-side-cart', {cancelable:true, detail:{trigger:trigger}}));
    }
    // The drawer can anticipate an opening using the same rules as a real click.
    cfg.findTrigger = findTrigger;
    function activate(event) {
        if (event.defaultPrevented || !event.cancelable || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
        const key = event.type === 'keydown';
        if (key ? (event.repeat || (event.key !== 'Enter' && event.key !== ' ')) : event.button !== 0) return;
        const target = event.target && (event.target.nodeType === 1 ? event.target : event.target.parentElement);
        const trigger = findTrigger(target);
        if (!trigger || (!event.isTrusted && !cfg.is_porto)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        // Some carts simulate a header click after a successful purchase.
        // Only a real pointer, keyboard or assistive-technology activation opens this drawer.
        if (!event.isTrusted) return;
        if (requestOpen(trigger)) return;
        pending = trigger;
        clearTimeout(timer);
        timer = setTimeout(() => {
            pending = null;
            location.assign(cartURL.href);
        }, 4500);
    }
    window.addEventListener('click', activate, true);
    window.addEventListener('keydown', activate, true);
    document.addEventListener('caatc:side-cart-ready', () => {
        if (pending && requestOpen(pending)) { clearTimeout(timer); pending = null; }
    });
    window.addEventListener('pagehide', () => { clearTimeout(timer); pending = null; });
})();
