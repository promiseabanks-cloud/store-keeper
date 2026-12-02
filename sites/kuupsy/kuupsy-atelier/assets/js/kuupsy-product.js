/* Kuupsy product page: cinematic hero, colour edits, lightbox, quantity stepper, tabs, carousel, size dialog. */
(function () {
    'use strict';

    document.documentElement.classList.add('kp-js');
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;


    // ---------------------------------------------------------------- hero + colours
    var root = document.querySelector('.kp-pdp');
    var payloadEl = document.getElementById('skf-product-data');
    var data = {};
    try { data = JSON.parse(payloadEl ? payloadEl.textContent : '{}') || {}; } catch (e) { data = {}; }

    var hero = document.querySelector('[data-kp-hero]');
    var slides = hero ? [].slice.call(hero.querySelectorAll('[data-kp-slide]')) : [];
    var dots = hero ? [].slice.call(hero.querySelectorAll('[data-kp-dot]')) : [];
    var tiles = [].slice.call(document.querySelectorAll('[data-kp-colour]'));
    var colourOption = data.colourOption || '';
    var names = data.colourNames || {};
    var grid = document.querySelector('[data-kp-grid]');
    var countEl = document.querySelector('[data-kp-count]');
    var galleryEl = document.querySelector('[data-kp-gallery]');
    var current = 0;
    var timer = null;
    var SLIDE_MS = 7000;

    slides.forEach(function (slide, index) { if (slide.classList.contains('is-active')) { current = index; } });

    function el(tag, className) { var node = document.createElement(tag); if (className) { node.className = className; } return node; }

    function showSlide(index, quiet) {
        if (!slides.length) { return; }
        current = (index + slides.length) % slides.length;
        slides.forEach(function (slide, i) { slide.classList.toggle('is-active', i === current); });
        dots.forEach(function (dot, i) {
            dot.classList.toggle('is-active', i === current);
            dot.setAttribute('aria-selected', i === current ? 'true' : 'false');
        });
        var slug = slides[current].getAttribute('data-colour') || '';
        var name = slides[current].getAttribute('data-name') || '';
        document.querySelectorAll('[data-kp-colour-name]').forEach(function (node) { node.textContent = name; });
        var idx = hero.querySelector('[data-kp-index]');
        if (idx) { idx.textContent = String(current + 1); }
        var colourLine = hero.querySelector('[data-kp-hero-colour]');
        if (colourLine) { colourLine.hidden = name === ''; }
        tiles.forEach(function (tile) {
            var on = tile.getAttribute('data-kp-colour') === slug;
            tile.classList.toggle('is-active', on);
            tile.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        // restart the dot progress animation
        if (hero.classList.contains('is-playing')) {
            hero.classList.remove('is-playing');
            void hero.offsetWidth;
            hero.classList.add('is-playing');
        }
        return { slug: slug, quiet: !!quiet };
    }

    function stopAuto() { if (timer) { window.clearInterval(timer); timer = null; } if (hero) { hero.classList.remove('is-playing'); } }
    function startAuto() {
        stopAuto();
        if (reduced || slides.length < 2 || !hero) { return; }
        hero.style.setProperty('--kp-slide-ms', SLIDE_MS + 'ms');
        hero.classList.add('is-playing');
        timer = window.setInterval(function () { goTo(current + 1, true); }, SLIDE_MS);
    }

    // Choose a colour everywhere: hero, tiles, gallery, and the real swatch (price, stock, URL).
    function setColour(slug, fromSwatch) {
        var index = -1;
        slides.forEach(function (slide, i) { if (slide.getAttribute('data-colour') === slug) { index = i; } });
        if (index >= 0) { showSlide(index); }
        if (!fromSwatch && colourOption) {
            var swatch = document.querySelector('[data-sk-swatch][data-option="' + colourOption + '"][data-value="' + slug + '"]');
            if (swatch) { swatch.click(); }
        }
        renderGallery(slug);
    }

    function goTo(index, auto) {
        var target = (index + slides.length) % slides.length;
        var slug = slides[target] ? slides[target].getAttribute('data-colour') : '';
        if (slug && colourOption) { setColour(slug, false); } else { showSlide(target); }
        if (!auto) { startAuto(); }
    }

    function photosFor(slug) {
        var list = (data.photos && data.photos[slug]) ? data.photos[slug].slice() : [];
        (data.generalPhotos || []).forEach(function (photo) {
            if (!list.some(function (p) { return p.src === photo.src; })) { list.push(photo); }
        });
        return list;
    }

    function renderGallery(slug) {
        if (!grid || !colourOption || !slug) { return; }
        var photos = photosFor(slug);
        grid.innerHTML = '';
        photos.forEach(function (photo, index) {
            var landscape = photo.w && photo.h && photo.w >= photo.h * 1.1;
            var figure = el('figure', 'kp-gal__item' + (landscape ? ' is-landscape' : '') + (reduced ? '' : ' is-in'));
            figure.style.setProperty('--i', String(Math.min(index, 8)));
            var button = el('button', 'kp-gal__open');
            button.type = 'button';
            button.setAttribute('data-kp-open', String(index));
            button.setAttribute('aria-label', 'View photo ' + (index + 1) + ' larger');
            var img = new Image();
            img.src = photo.src;
            if (photo.srcset) { img.setAttribute('srcset', photo.srcset); img.sizes = '(min-width: 1024px) 46vw, 100vw'; }
            img.alt = photo.alt || data.productName || '';
            if (photo.w) { img.width = photo.w; }
            if (photo.h) { img.height = photo.h; }
            img.decoding = 'async';
            if (index > 1) { img.loading = 'lazy'; }
            button.appendChild(img);
            figure.appendChild(button);
            grid.appendChild(figure);
            if (!reduced) { figure.style.opacity = '0'; window.requestAnimationFrame(function () { figure.style.opacity = ''; }); }
        });
        if (countEl) { countEl.textContent = photos.length + (photos.length === 1 ? ' photo' : ' photos'); }
        if (galleryEl) { galleryEl.hidden = photos.length === 0; }
    }

    if (hero && slides.length) {
        hero.classList.add('is-ready');
        window.requestAnimationFrame(function () { hero.classList.add('is-ready'); });

        var prev = hero.querySelector('[data-kp-prev-slide]');
        var next = hero.querySelector('[data-kp-next-slide]');
        if (prev) { prev.addEventListener('click', function () { goTo(current - 1); }); }
        if (next) { next.addEventListener('click', function () { goTo(current + 1); }); }
        dots.forEach(function (dot) {
            dot.addEventListener('click', function () { goTo(parseInt(dot.getAttribute('data-kp-dot'), 10) || 0); });
        });

        // keyboard when the hero is on screen, swipe on touch
        document.addEventListener('keydown', function (event) {
            if (document.querySelector('.kp-lightbox[open]') || /input|textarea|select/i.test((event.target || {}).tagName || '')) { return; }
            var box = hero.getBoundingClientRect();
            if (box.bottom < 80 || box.top > window.innerHeight * .6) { return; }
            if (event.key === 'ArrowLeft') { goTo(current - 1); } else if (event.key === 'ArrowRight') { goTo(current + 1); }
        });
        var startX = null, startY = 0;
        hero.addEventListener('touchstart', function (event) { startX = event.touches[0].clientX; startY = event.touches[0].clientY; }, { passive: true });
        hero.addEventListener('touchend', function (event) {
            if (startX === null) { return; }
            var dx = event.changedTouches[0].clientX - startX, dy = event.changedTouches[0].clientY - startY;
            startX = null;
            if (Math.abs(dx) > 48 && Math.abs(dx) > Math.abs(dy) * 1.4) { goTo(current + (dx < 0 ? 1 : -1)); }
        }, { passive: true });

        // only run while visible
        hero.addEventListener('mouseenter', stopAuto);
        hero.addEventListener('mouseleave', startAuto);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) { if (entry.isIntersecting) { startAuto(); } else { stopAuto(); } });
            }, { threshold: .35 }).observe(hero);
        } else {
            startAuto();
        }
    }

    tiles.forEach(function (tile) {
        tile.addEventListener('click', function () {
            setColour(tile.getAttribute('data-kp-colour'), false);
            startAuto();
            var stage = document.getElementById('kp-stage');
            if (stage && stage.getBoundingClientRect().top > window.innerHeight * .8) {
                stage.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
            }
        });
    });

    // The real colour swatch in the buying panel drives the same state.
    if (root && colourOption) {
        root.addEventListener('click', function (event) {
            var swatch = event.target.closest ? event.target.closest('[data-sk-swatch]') : null;
            if (swatch && swatch.getAttribute('data-option') === colourOption && event.isTrusted) {
                setColour(swatch.getAttribute('data-value'), true);
                startAuto();
            }
        });
    }

    // ---------------------------------------------------------------- reveal on scroll
    var revealTargets = [].slice.call(document.querySelectorAll('[data-kp-reveal], .kp-gal__item'));
    if ('IntersectionObserver' in window && !reduced) {
        var seen = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { entry.target.classList.add('is-in'); seen.unobserve(entry.target); }
            });
        }, { threshold: .08, rootMargin: '0px 0px -6% 0px' });
        revealTargets.forEach(function (node) { seen.observe(node); });
        // gallery items added later by a colour change
        if (grid) {
            new MutationObserver(function () {
                [].forEach.call(grid.querySelectorAll('.kp-gal__item:not(.is-in)'), function (node) { seen.observe(node); });
            }).observe(grid, { childList: true });
        }
    } else {
        revealTargets.forEach(function (node) { node.classList.add('is-in'); });
    }

    // ---------------------------------------------------------------- lightbox
    var box = null, boxImg, boxCount, boxList = [], boxIndex = 0;
    function buildBox() {
        box = el('dialog', 'kp-lightbox');
        box.setAttribute('aria-label', 'Photos');
        box.innerHTML = '<div class="kp-lightbox__stage"><img class="kp-lightbox__img" alt="" /></div>' +
            '<button type="button" class="kp-lightbox__btn kp-lightbox__close" aria-label="Close">&times;</button>' +
            '<button type="button" class="kp-lightbox__btn kp-lightbox__prev" aria-label="Previous">&#8249;</button>' +
            '<button type="button" class="kp-lightbox__btn kp-lightbox__next" aria-label="Next">&#8250;</button>' +
            '<p class="kp-lightbox__count"></p>';
        document.body.appendChild(box);
        boxImg = box.querySelector('.kp-lightbox__img');
        boxCount = box.querySelector('.kp-lightbox__count');
        box.querySelector('.kp-lightbox__close').addEventListener('click', function () { box.close(); });
        box.querySelector('.kp-lightbox__prev').addEventListener('click', function () { showBox(boxIndex - 1); });
        box.querySelector('.kp-lightbox__next').addEventListener('click', function () { showBox(boxIndex + 1); });
        box.addEventListener('click', function (event) { if (event.target === box || event.target.classList.contains('kp-lightbox__stage')) { box.close(); } });
        box.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') { showBox(boxIndex - 1); } else if (event.key === 'ArrowRight') { showBox(boxIndex + 1); }
        });
        var sx = null;
        box.addEventListener('touchstart', function (event) { sx = event.touches[0].clientX; }, { passive: true });
        box.addEventListener('touchend', function (event) {
            if (sx === null) { return; }
            var dx = event.changedTouches[0].clientX - sx; sx = null;
            if (Math.abs(dx) > 50) { showBox(boxIndex + (dx < 0 ? 1 : -1)); }
        }, { passive: true });
    }
    function showBox(index) {
        if (!boxList.length) { return; }
        boxIndex = (index + boxList.length) % boxList.length;
        var item = boxList[boxIndex];
        boxImg.style.animation = 'none'; void boxImg.offsetWidth; boxImg.style.animation = '';
        boxImg.src = item.src;
        if (item.srcset) { boxImg.setAttribute('srcset', item.srcset); boxImg.sizes = '100vw'; } else { boxImg.removeAttribute('srcset'); }
        boxImg.alt = item.alt;
        boxCount.textContent = (boxIndex + 1) + ' / ' + boxList.length;
    }
    if (grid && typeof HTMLDialogElement !== 'undefined') {
        grid.addEventListener('click', function (event) {
            var open = event.target.closest ? event.target.closest('[data-kp-open]') : null;
            if (!open) { return; }
            if (!box) { buildBox(); }
            boxList = [].map.call(grid.querySelectorAll('.kp-gal__open img'), function (img) {
                return { src: img.currentSrc || img.src, srcset: img.getAttribute('srcset') || '', alt: img.alt };
            });
            // original (non-thumbnail) src is better than currentSrc when it exists
            boxList = [].map.call(grid.querySelectorAll('.kp-gal__open img'), function (img) {
                return { src: img.getAttribute('src'), srcset: img.getAttribute('srcset') || '', alt: img.alt };
            });
            var idx = [].indexOf.call(grid.querySelectorAll('[data-kp-open]'), open);
            box.showModal();
            showBox(Math.max(0, idx));
        });
    }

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
