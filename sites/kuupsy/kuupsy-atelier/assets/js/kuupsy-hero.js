/* Kuupsy shop hero slider: autoplay, swipe, arrows, light parallax. */
(function () {
    'use strict';

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-kp-hero]').forEach(function (hero) {
        var slides = [].slice.call(hero.querySelectorAll('[data-kp-slide]'));
        var now = hero.querySelector('[data-kp-now]');
        var bar = hero.querySelector('[data-kp-progress]');
        var stage = hero.querySelector('.kp-hero__stage');
        var index = 0, timer = null, paused = false, startedAt = 0, raf = 0;
        var DELAY = 6500;

        function pad(n) { return (n < 10 ? '0' : '') + n; }

        function show(next) {
            index = (next + slides.length) % slides.length;
            slides.forEach(function (slide, i) {
                var on = i === index;
                slide.classList.toggle('is-active', on);
                if (on) { slide.removeAttribute('aria-hidden'); } else { slide.setAttribute('aria-hidden', 'true'); }
                var link = slide.querySelector('.kp-hero__figure');
                if (link && on) {
                    var img = link.querySelector('img');
                    if (img) { img.loading = 'eager'; }
                }
            });
            if (now) { now.textContent = pad(index + 1); }
            restart();
        }

        function tick(time) {
            if (!startedAt) { startedAt = time; }
            var pct = Math.min(1, (time - startedAt) / DELAY);
            if (bar) { bar.style.transform = 'scaleX(' + pct + ')'; }
            if (pct >= 1) { show(index + 1); return; }
            raf = requestAnimationFrame(tick);
        }

        function restart() {
            cancelAnimationFrame(raf);
            startedAt = 0;
            if (bar) { bar.style.transform = 'scaleX(0)'; }
            if (slides.length > 1 && !paused && !reduced && !document.hidden) {
                raf = requestAnimationFrame(tick);
            }
        }

        function pause(state) { paused = state; restart(); }

        var prev = hero.querySelector('[data-kp-prev]');
        var next = hero.querySelector('[data-kp-next]');
        if (prev) { prev.addEventListener('click', function () { show(index - 1); }); }
        if (next) { next.addEventListener('click', function () { show(index + 1); }); }

        // Swipe.
        var x0 = null, y0 = null;
        stage.addEventListener('touchstart', function (e) {
            x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; pause(true);
        }, { passive: true });
        stage.addEventListener('touchend', function (e) {
            if (x0 !== null) {
                var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
                if (Math.abs(dx) > 44 && Math.abs(dx) > Math.abs(dy)) { show(index + (dx < 0 ? 1 : -1)); }
            }
            x0 = y0 = null; pause(false);
        }, { passive: true });

        hero.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') { show(index + 1); }
            if (e.key === 'ArrowLeft') { show(index - 1); }
        });

        // Pointer parallax on fine pointers.
        if (window.matchMedia && window.matchMedia('(hover: hover)').matches && !reduced) {
            stage.addEventListener('mousemove', function (e) {
                var r = stage.getBoundingClientRect();
                stage.style.setProperty('--kp-px', ((e.clientX - r.left) / r.width - .5).toFixed(3));
            });
            stage.addEventListener('mouseenter', function () { pause(true); });
            stage.addEventListener('mouseleave', function () { stage.style.setProperty('--kp-px', 0); pause(false); });
        }

        document.addEventListener('visibilitychange', restart);
        restart();
    });
})();
