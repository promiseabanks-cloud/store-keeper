/* Kuupsy product page: quantity stepper, description tabs, carousel arrows. */
(function () {
    'use strict';

    document.querySelectorAll('[data-kp-qty]').forEach(function (box) {
        var input = box.querySelector('input');
        var step = function (delta) {
            var min = parseInt(input.min || '1', 10), max = parseInt(input.max || '99', 10);
            var next = Math.min(max, Math.max(min, (parseInt(input.value, 10) || min) + delta));
            input.value = next;
        };
        box.querySelector('[data-kp-qty-minus]').addEventListener('click', function () { step(-1); });
        box.querySelector('[data-kp-qty-plus]').addEventListener('click', function () { step(1); });
    });

    document.querySelectorAll('[data-kp-tabs]').forEach(function (root) {
        var tabs = [].slice.call(root.querySelectorAll('[data-kp-tab]'));
        var panels = [].slice.call(root.querySelectorAll('[data-kp-panel]'));
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                tabs.forEach(function (t) {
                    var on = t === tab;
                    t.classList.toggle('is-active', on);
                    t.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                panels.forEach(function (panel) {
                    panel.hidden = panel.getAttribute('data-kp-panel') !== tab.getAttribute('data-kp-tab');
                });
            });
        });
    });

    document.querySelectorAll('[data-kp-carousel]').forEach(function (root) {
        var track = root.querySelector('[data-kp-track]');
        var move = function (dir) {
            var card = track.querySelector('.skf-card');
            var width = card ? card.getBoundingClientRect().width + 12 : 240;
            track.scrollBy({ left: dir * width * 2, behavior: 'smooth' });
        };
        root.querySelector('[data-kp-prev]').addEventListener('click', function () { move(-1); });
        root.querySelector('[data-kp-next]').addEventListener('click', function () { move(1); });
    });

    // Size guide opens in a dialog on the product page.
    var dialog = document.querySelector('[data-kp-size-dialog]');
    if (dialog && typeof dialog.showModal === 'function') {
        document.querySelectorAll('[data-kp-size-open]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-kp-size-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } });
    }
})();
