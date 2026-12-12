(function () {
    'use strict';

    const dialog = document.getElementById('caatc-delivery-film-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const video = dialog.querySelector('video');
    const closeButton = dialog.querySelector('.caatc-film-close');
    let opener = null;

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target instanceof Element && event.target.closest('a.caatc-delivery__film');
        if (!link || dialog.open) return;

        dialog.showModal();
        event.preventDefault();
        opener = link;
        video.src = link.href;
        video.play().catch(function () {
            // Native controls remain usable when autoplay is restricted.
        });
    });

    closeButton.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () {
        if (dialog.open) return;
        video.pause();
        video.removeAttribute('src');
        video.load();
        if (opener && opener.isConnected && opener.getClientRects().length) {
            opener.focus({ preventScroll: true });
        }
        opener = null;
    });
}());
