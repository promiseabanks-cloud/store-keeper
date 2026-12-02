/* Kuupsy Lookbook: reveal on scroll and the arrows on each look's piece slider. */
(function () {
    'use strict';

    document.documentElement.classList.add('kp-js');
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var targets = [].slice.call(document.querySelectorAll('[data-kp-reveal], [data-kp-look]'));
    if ('IntersectionObserver' in window && !reduced) {
        var seen = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { entry.target.classList.add('is-in'); seen.unobserve(entry.target); }
            });
        }, { threshold: .12, rootMargin: '0px 0px -6% 0px' });
        targets.forEach(function (node) { seen.observe(node); });
    } else {
        targets.forEach(function (node) { node.classList.add('is-in'); });
    }

    document.querySelectorAll('[data-kp-rail]').forEach(function (rail) {
        var track = rail.querySelector('[data-kp-rail-track]');
        var step = function (dir) {
            var piece = track.querySelector('.kp-look__piece');
            var width = piece ? piece.getBoundingClientRect().width + 16 : 260;
            track.scrollBy({ left: dir * width * 2, behavior: reduced ? 'auto' : 'smooth' });
        };
        var prev = rail.querySelector('[data-kp-rail-prev]');
        var next = rail.querySelector('[data-kp-rail-next]');
        if (prev) { prev.addEventListener('click', function () { step(-1); }); }
        if (next) { next.addEventListener('click', function () { step(1); }); }
    });
})();
