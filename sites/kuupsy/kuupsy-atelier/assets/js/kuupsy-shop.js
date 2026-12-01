/* Kuupsy shop: search sheet for the bottom tab bar. */
(function () {
    'use strict';

    // Header turns solid once scrolled, and from the start on pages without a hero.
    var head = document.querySelector('.kp-shophead');
    if (head) {
        var hasHero = !!document.querySelector('.kp-hero');
        var sync = function () {
            head.classList.toggle('is-solid', !hasHero || window.scrollY > 40);
        };
        sync();
        window.addEventListener('scroll', sync, { passive: true });
    }

    var sheet = document.getElementById('kp-search');
    if (!sheet) {
        return;
    }
    var input = sheet.querySelector('input[type="search"]');

    function open(event) {
        if (event) {
            event.preventDefault();
        }
        sheet.hidden = false;
        document.documentElement.classList.add('kp-search-open');
        window.setTimeout(function () { input && input.focus(); }, 30);
    }

    function close() {
        sheet.hidden = true;
        document.documentElement.classList.remove('kp-search-open');
    }

    document.querySelectorAll('[data-kp-search-open]').forEach(function (link) {
        link.addEventListener('click', open);
    });
    document.querySelectorAll('[data-kp-search-close]').forEach(function (button) {
        button.addEventListener('click', close);
    });
    sheet.addEventListener('click', function (event) {
        if (event.target === sheet) {
            close();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !sheet.hidden) {
            close();
        }
    });

    if (window.location.hash === '#search') {
        open();
    }
})();
