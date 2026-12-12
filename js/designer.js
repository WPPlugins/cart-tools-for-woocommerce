(function () {
    'use strict';

    const rootSelector = 'form[data-d-root]';
    const initialized = new WeakSet();

    function contrast(hex) {
        const rgb = hex.slice(1).match(/../g).map(value => parseInt(value, 16) / 255)
            .map(value => value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4));
        return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722 > 0.179 ? '#000000' : '#ffffff';
    }

    function setToken(panel, input) {
        const field = input.dataset.dToken;
        const preview = panel.querySelector('[data-d-viewport]');
        if (field === 'size') {
            preview.dataset.dSize = input.value;
        } else {
            const dimension = field === 'radius' || field === 'width';
            if (!input.validity.valid) return;
            preview.style.setProperty('--d-' + field, input.value + (dimension ? 'px' : ''));
            if (field === 'accent') preview.style.setProperty('--d-contrast', contrast(input.value));
        }
        const hex = panel.querySelector('[data-d-hex="' + field + '"]');
        if (hex) hex.value = input.value.toUpperCase();
    }

    function updateMode(panel) {
        const enabled = panel.querySelector('[data-d-enable]').checked;
        panel.querySelector('[data-d-draft]').hidden = enabled;
        panel.querySelector('[data-d-active]').hidden = !enabled;
    }

    function enable(panel) {
        panel.querySelector('[data-d-enable]').checked = true;
        updateMode(panel);
    }

    function fit(panel) {
        if (!panel || panel.hidden) return;
        const viewport = panel.querySelector('[data-d-viewport]');
        const width = viewport.dataset.dDevice === 'mobile' ? 375 : 980;
        const height = viewport.dataset.dDevice === 'mobile' ? 525 : 510;
        const scale = Math.min(1, viewport.clientWidth / width);
        if (scale <= 0) return;
        viewport.style.setProperty('--d-screen-width', width + 'px');
        viewport.style.setProperty('--d-screen-height', height + 'px');
        viewport.style.setProperty('--d-scale', scale);
        viewport.style.setProperty('--d-stage-height', Math.ceil(height * scale) + 'px');
    }

    function selectTab(root, name, focus) {
        root.querySelectorAll('[data-d-tab]').forEach(tab => {
            const selected = tab.dataset.dTab === name;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            if (selected && focus) tab.focus();
        });
        root.querySelectorAll('[data-d-component]').forEach(panel => {
            panel.hidden = panel.dataset.dComponent !== name;
            if (!panel.hidden) fit(panel);
        });
    }

    function setDevice(root, device) {
        root.querySelectorAll('[data-d-component]').forEach(panel => {
            panel.querySelector('[data-d-viewport]').dataset.dDevice = device;
            panel.querySelectorAll('[data-d-device-choice]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.dDeviceChoice === device));
            });
            fit(panel);
        });
    }

    function edit(panel, input, commit) {
        if (input.hasAttribute('data-d-token')) {
            setToken(panel, input);
            enable(panel);
        } else if (input.hasAttribute('data-d-hex')) {
            let hex = input.value.trim().replace(/^#/, '');
            if (commit && /^[0-9a-f]{3}$/i.test(hex)) hex = hex.replace(/./g, char => char + char);
            if (/^[0-9a-f]{6}$/i.test(hex)) {
                const picker = panel.querySelector('[data-d-token="' + input.dataset.dHex + '"]');
                picker.value = '#' + hex;
                setToken(panel, picker);
                enable(panel);
            }
        } else if (input.hasAttribute('data-d-copy')) {
            const target = panel.querySelector('[data-d-copy-preview="' + input.dataset.dCopy + '"]');
            target.textContent = input.value || target.dataset.dFallback || '';
        } else if (input.hasAttribute('data-d-enable')) {
            updateMode(panel);
        } else if (input.hasAttribute('data-d-hover')) {
            panel.querySelector('[data-d-viewport]').classList.toggle('caatc-d-show-hover', input.checked);
        }
    }

    function initialize(root) {
        if (initialized.has(root)) return;
        initialized.add(root);
        root.querySelectorAll('[data-d-component]').forEach(panel => {
            panel.querySelectorAll('[data-d-token]').forEach(input => setToken(panel, input));
            updateMode(panel);
            fit(panel);
        });
        root.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) return;
            if (button.hasAttribute('data-d-tab')) {
                selectTab(root, button.dataset.dTab, false);
            } else if (button.hasAttribute('data-d-device-choice')) {
                setDevice(root, button.dataset.dDeviceChoice);
            } else if (button.hasAttribute('data-d-reset')) {
                const panel = button.closest('[data-d-component]');
                const defaults = JSON.parse(panel.dataset.dNeutral);
                panel.querySelectorAll('[data-d-token]').forEach(input => {
                    input.value = defaults[input.dataset.dToken];
                    setToken(panel, input);
                });
                enable(panel);
            }
        });
        root.addEventListener('keydown', event => {
            if (!event.target.matches('[data-d-tab]')) return;
            const tabs = Array.from(root.querySelectorAll('[data-d-tab]'));
            const current = tabs.indexOf(event.target);
            const rtl = getComputedStyle(root).direction === 'rtl' ? -1 : 1;
            const targets = {Home:0, End:tabs.length - 1, ArrowLeft:(current - rtl + tabs.length) % tabs.length,
                ArrowRight:(current + rtl + tabs.length) % tabs.length};
            if (!(event.key in targets)) return;
            event.preventDefault();
            selectTab(root, tabs[targets[event.key]].dataset.dTab, true);
        });
        ['input', 'change'].forEach(type => root.addEventListener(type, event => {
            const panel = event.target.closest('[data-d-component]');
            if (panel) edit(panel, event.target, type === 'change');
        }));
        // Browser form validation must be able to focus an invalid control on another tab.
        root.addEventListener('invalid', event => {
            const first = root.querySelector(':invalid');
            const panel = event.target.closest('[data-d-component]');
            if (panel && event.target === first) selectTab(root, panel.dataset.dComponent, false);
        }, true);
    }

    function start() {
        const host = document.getElementById('tab-content');
        if (!host) return;
        function scan() {
            const root = host.querySelector(rootSelector);
            if (root) initialize(root);
        }
        function resize() {
            fit(host.querySelector('[data-d-component]:not([hidden])'));
        }
        scan();
        new MutationObserver(scan).observe(host, {childList:true});
        if ('ResizeObserver' in window) new ResizeObserver(resize).observe(host);
        else window.addEventListener('resize', resize);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
    else start();
}());
