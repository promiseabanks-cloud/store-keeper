/**
 * Store Keeper back office: photos and colours of one product.
 *
 * Drop in a product's photos. Each one is read in the browser to find the colour
 * of the garment, photos of the same colour are grouped, and each group becomes a
 * colour button on the product page that loads that colour's own photos.
 * Everything can be corrected here before saving: rename a colour, change its
 * shade, move a photo to another colour, reorder, choose the cover photo.
 *
 * Loaded after screens.js (it adds to window.storekeeperScreens) and after
 * colour-detect.js (window.SKColour).
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.element || !wp.apiFetch) {
        return;
    }

    var el = wp.element.createElement;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var useRef = wp.element.useRef;
    var apiFetch = wp.apiFetch;

    // This file loads before admin.js, which is the script WordPress attaches
    // window.storekeeperAdmin to, so the settings are read when needed, not now.
    function settings() {
        return window.storekeeperAdmin || {};
    }

    function restRoot() {
        return (settings().root || '/wp-json/storekeeper/v1').replace(/\/$/, '');
    }
    var NONE = 'none';
    var ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

    var keyCounter = 0;
    function nextKey() {
        keyCounter += 1;
        return 'g' + keyCounter;
    }

    function loadBitmap(file) {
        function viaImage() {
            return new Promise(function (resolve, reject) {
                var url = URL.createObjectURL(file);
                var image = new Image();
                image.onload = function () {
                    URL.revokeObjectURL(url);
                    resolve(image);
                };
                image.onerror = function () {
                    URL.revokeObjectURL(url);
                    reject(new Error('Could not read ' + file.name));
                };
                image.src = url;
            });
        }

        if (window.createImageBitmap) {
            return window.createImageBitmap(file).catch(viaImage);
        }

        return viaImage();
    }

    /** Read the garment colour from the file itself, before it is uploaded. */
    function analyseFile(file) {
        return loadBitmap(file).then(function (bitmap) {
            var scale = Math.min(1, 220 / Math.max(bitmap.width, bitmap.height));
            var w = Math.max(1, Math.round(bitmap.width * scale));
            var h = Math.max(1, Math.round(bitmap.height * scale));
            var canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            var context = canvas.getContext('2d', { willReadFrequently: true });
            context.drawImage(bitmap, 0, 0, w, h);
            if (bitmap.close) {
                bitmap.close();
            }

            return window.SKColour.analyse(context.getImageData(0, 0, w, h).data, w, h);
        });
    }

    /**
     * Upload one photo. fetch is used directly so that when the server answers with
     * something that is not JSON (a firewall page, a PHP notice, a size limit) the
     * message says what it was, instead of a bare "not a valid JSON response".
     */
    function upload(file, productName) {
        var body = new FormData();
        body.append('file', file, file.name);
        body.append('alt_text', productName);
        body.append('title', productName);

        return fetch(settings().mediaUrl || '/wp-json/wp/v2/media', {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': settings().nonce || '' }
        }).then(function (response) {
            return response.text().then(function (text) {
                var data = null;
                try {
                    data = JSON.parse(text);
                } catch (error) {
                    // A PHP notice printed before the JSON would break a strict parse.
                    var start = text.indexOf('{"');
                    if (start > 0) {
                        try {
                            data = JSON.parse(text.slice(start));
                        } catch (second) {
                            data = null;
                        }
                    }
                }

                if (response.ok && data && data.id) {
                    return data;
                }

                var reason = data && data.message
                    ? data.message
                    : text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
                throw new Error('HTTP ' + response.status + (reason ? ': ' + reason : ''));
            });
        });
    }

    function thumbOf(media) {
        var sizes = (media.media_details && media.media_details.sizes) || {};
        var pick = sizes.medium || sizes.thumbnail || null;

        var details = media.media_details || {};

        return {
            id: media.id,
            thumb: pick ? pick.source_url : media.source_url,
            url: media.source_url,
            w: details.width || 0,
            h: details.height || 0
        };
    }

    function fromServer(data) {
        return {
            groups: (data.groups || []).map(function (group) {
                return {
                    key: nextKey(),
                    name: group.name,
                    hex: group.hex || '#999999',
                    photos: group.photos || []
                };
            }),
            general: data.general || []
        };
    }

    function ProductPhotos(props) {
        var row = props.row;

        var loadedState = useState(false);
        var loaded = loadedState[0];
        var setLoaded = loadedState[1];

        var groupsState = useState([]);
        var groups = groupsState[0];
        var setGroups = groupsState[1];

        var generalState = useState([]);
        var general = generalState[0];
        var setGeneral = generalState[1];

        var onHandState = useState(0);
        var onHand = onHandState[0];
        var setOnHand = onHandState[1];

        var dirtyState = useState(false);
        var dirty = dirtyState[0];
        var setDirty = dirtyState[1];

        var busyState = useState(false);
        var busy = busyState[0];
        var setBusy = busyState[1];

        var progressState = useState(null);
        var progress = progressState[0];
        var setProgress = progressState[1];

        var messageState = useState(null);
        var message = messageState[0];
        var setMessage = messageState[1];

        var overState = useState(false);
        var over = overState[0];
        var setOver = overState[1];

        var input = useRef(null);
        var panel = useRef(null);

        // The panel opens under the product row, which is often below the fold: bring it into view.
        useEffect(function () {
            if (panel.current && panel.current.scrollIntoView) {
                panel.current.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }, []);

        useEffect(function () {
            apiFetch({ url: restRoot() + '/products/' + row.uuid + '/photos' }).then(function (response) {
                var state = fromServer(response.data);
                setGroups(state.groups);
                setGeneral(state.general);
                setOnHand(response.data.on_hand || 0);
                setLoaded(true);
            }).catch(function (failure) {
                setMessage({ tone: 'bad', text: failure.message || 'Could not load the photos.' });
            });
        }, [row.uuid]);

        function change(nextGroups, nextGeneral) {
            setGroups(nextGroups);
            setGeneral(nextGeneral);
            setDirty(true);
            setMessage(null);
        }

        function copyGroups() {
            return groups.map(function (group) {
                return Object.assign({}, group, { photos: group.photos.slice() });
            });
        }

        // Add photos: read the colour, upload, then place each photo with its colour.
        function addFiles(fileList) {
            var files = Array.prototype.slice.call(fileList || []).filter(function (file) {
                return ALLOWED.indexOf(file.type) !== -1;
            });
            var skipped = (fileList ? fileList.length : 0) - files.length;

            if (files.length === 0) {
                setMessage({ tone: 'bad', text: 'Choose JPEG, PNG or WebP photos.' });
                return;
            }

            if (!window.SKColour) {
                setMessage({ tone: 'bad', text: 'Colour detection did not load. Refresh the page and try again.' });
                return;
            }

            files.sort(function (a, b) { return a.name < b.name ? -1 : (a.name > b.name ? 1 : 0); });
            setBusy(true);
            setMessage(null);

            var results = [];
            var failed = 0;
            var firstError = '';
            var index = 0;

            function next() {
                if (index >= files.length) {
                    return Promise.resolve();
                }

                var file = files[index];
                index += 1;
                setProgress('Uploading ' + index + ' of ' + files.length + '…');

                return analyseFile(file).catch(function () {
                    return null;
                }).then(function (colour) {
                    return upload(file, row.name).then(function (media) {
                        results.push({ photo: thumbOf(media), colour: colour });
                    });
                }).catch(function (failure) {
                    failed += 1;
                    if (!firstError) {
                        firstError = (failure && failure.message) ? failure.message : 'The server refused the upload.';
                    }
                }).then(next);
            }

            next().then(function () {
                var nextGroups = copyGroups();
                var nextGeneral = general.slice();
                var detected = results.filter(function (item) { return item.colour; });
                var undetected = results.filter(function (item) { return !item.colour; });

                var fresh = window.SKColour.groupByColour(detected.map(function (item) {
                    return { lab: item.colour.lab, rgb: item.colour.rgb, photo: item.photo };
                }));

                fresh.forEach(function (group) {
                    var rgb = window.SKColour.hexToRgb(group.hex);
                    var lab = window.SKColour.rgbToLab(rgb[0], rgb[1], rgb[2]);
                    var target = null;
                    var best = 17;

                    nextGroups.forEach(function (existing) {
                        var existingRgb = window.SKColour.hexToRgb(existing.hex);
                        var d = window.SKColour.distance(lab, window.SKColour.rgbToLab(existingRgb[0], existingRgb[1], existingRgb[2]));
                        if (d <= best) {
                            best = d;
                            target = existing;
                        }
                    });

                    if (target) {
                        group.items.forEach(function (item) { target.photos.push(item.photo); });
                    } else {
                        var taken = nextGroups.map(function (existing) { return existing.name; });
                        var name = group.name;
                        var suffix = 2;
                        while (taken.indexOf(name) !== -1) {
                            name = group.name + ' ' + suffix;
                            suffix += 1;
                        }
                        nextGroups.push({
                            key: nextKey(),
                            name: name,
                            hex: group.hex,
                            photos: group.items.map(function (item) { return item.photo; })
                        });
                    }
                });

                undetected.forEach(function (item) { nextGeneral.push(item.photo); });

                change(nextGroups, nextGeneral);
                setProgress(null);
                setBusy(false);

                var notes = [];
                notes.push(results.length + ' photo(s) added and sorted by colour. Check the names, then save.');
                if (failed > 0) {
                    notes.push(failed + ' could not be uploaded. The server said: ' + firstError);
                }
                if (skipped > 0) {
                    notes.push(skipped + ' skipped (not JPEG, PNG or WebP).');
                }
                setMessage({ tone: failed > 0 ? 'bad' : 'good', text: notes.join(' ') });
            });
        }

        function locate(photoId) {
            for (var g = 0; g < groups.length; g++) {
                for (var p = 0; p < groups[g].photos.length; p++) {
                    if (groups[g].photos[p].id === photoId) {
                        return { group: g, index: p };
                    }
                }
            }
            for (var q = 0; q < general.length; q++) {
                if (general[q].id === photoId) {
                    return { group: NONE, index: q };
                }
            }
            return null;
        }

        function listOf(nextGroups, nextGeneral, where) {
            return where === NONE ? nextGeneral : nextGroups[where].photos;
        }

        function movePhoto(photoId, to) {
            var at = locate(photoId);
            if (!at) {
                return;
            }
            var nextGroups = copyGroups();
            var nextGeneral = general.slice();
            var photo = listOf(nextGroups, nextGeneral, at.group).splice(at.index, 1)[0];
            listOf(nextGroups, nextGeneral, to === NONE ? NONE : Number(to)).push(photo);
            change(nextGroups, nextGeneral);
        }

        function shift(photoId, delta) {
            var at = locate(photoId);
            if (!at) {
                return;
            }
            var nextGroups = copyGroups();
            var nextGeneral = general.slice();
            var list = listOf(nextGroups, nextGeneral, at.group);
            var target = at.index + delta;
            if (target < 0 || target >= list.length) {
                return;
            }
            var photo = list.splice(at.index, 1)[0];
            list.splice(target, 0, photo);
            change(nextGroups, nextGeneral);
        }

        function makeCover(photoId) {
            var at = locate(photoId);
            if (!at) {
                return;
            }
            var nextGroups = copyGroups();
            var nextGeneral = general.slice();
            var list = listOf(nextGroups, nextGeneral, at.group);
            var photo = list.splice(at.index, 1)[0];
            list.unshift(photo);
            change(nextGroups, nextGeneral);
        }

        function isWide(photo) {
            return !!photo && photo.w > 0 && photo.h > 0 && photo.w > photo.h;
        }

        // The product page opens each colour on its first landscape photo.
        function heroOf(list) {
            for (var i = 0; i < list.length; i++) {
                if (isWide(list[i])) {
                    return list[i].id;
                }
            }
            return null;
        }

        function makeHero(photoId) {
            var at = locate(photoId);
            if (!at || at.group === NONE) {
                return;
            }
            var nextGroups = copyGroups();
            var nextGeneral = general.slice();
            var list = listOf(nextGroups, nextGeneral, at.group);
            var photo = list.splice(at.index, 1)[0];
            var first = 0;
            for (var i = 0; i < list.length; i++) {
                if (isWide(list[i])) {
                    first = i;
                    break;
                }
            }
            list.splice(first, 0, photo);
            change(nextGroups, nextGeneral);
        }

        function removePhoto(photoId) {
            var at = locate(photoId);
            if (!at) {
                return;
            }
            var nextGroups = copyGroups();
            var nextGeneral = general.slice();
            listOf(nextGroups, nextGeneral, at.group).splice(at.index, 1);
            change(nextGroups, nextGeneral);
        }

        function patchGroup(index, patch) {
            var nextGroups = copyGroups();
            nextGroups[index] = Object.assign({}, nextGroups[index], patch);
            change(nextGroups, general.slice());
        }

        function removeGroup(index) {
            var nextGroups = copyGroups();
            var removed = nextGroups.splice(index, 1)[0];
            change(nextGroups, general.concat(removed.photos));
        }

        function save() {
            var named = groups.filter(function (group) { return group.photos.length > 0 || group.name.trim() !== ''; });
            for (var i = 0; i < named.length; i++) {
                if (named[i].name.trim() === '') {
                    setMessage({ tone: 'bad', text: 'Give every colour a name before saving.' });
                    return;
                }
            }

            setBusy(true);
            setMessage(null);

            apiFetch({
                url: restRoot() + '/products/' + row.uuid + '/photos',
                method: 'PUT',
                data: {
                    groups: named.map(function (group) {
                        return {
                            name: group.name.trim(),
                            hex: group.hex,
                            photos: group.photos.map(function (photo) { return photo.id; })
                        };
                    }),
                    general: general.map(function (photo) { return photo.id; })
                }
            }).then(function (response) {
                var state = fromServer(response.data);
                setGroups(state.groups);
                setGeneral(state.general);
                setOnHand(response.data.on_hand || 0);
                setDirty(false);

                var text = 'Saved. The product page now shows these colours.';
                if (response.data.new_variants > 0) {
                    text += ' ' + response.data.new_variants + ' new colour option(s) were created';
                    text += (row.fulfilment_mode || 'stock') === 'stock'
                        ? ' with no stock yet. Add their stock under Inventory.'
                        : ' (made to order, so no stock is needed).';
                }
                if (response.data.archived_variants > 0) {
                    text += ' ' + response.data.archived_variants + ' option(s) for removed colours were retired; their order history is kept.';
                }
                setMessage({ tone: 'good', text: text });
                if (props.onSaved) {
                    props.onSaved();
                }
            }).catch(function (failure) {
                setMessage({ tone: 'bad', text: failure.message || 'Could not save the photos.' });
            }).then(function () {
                setBusy(false);
            });
        }

        function moveSelect(photo, currentWhere) {
            var options = groups.map(function (group, index) {
                return el('option', { key: group.key, value: String(index) }, group.name || 'Unnamed colour');
            });
            options.push(el('option', { key: NONE, value: NONE }, 'No colour (every colour)'));

            return el('select', {
                className: 'sk-photo-move',
                'aria-label': 'Move photo to another colour',
                value: String(currentWhere),
                onChange: function (event) { movePhoto(photo.id, event.target.value); }
            }, options);
        }

        function tile(photo, where, position, length, heroId) {
            return el('li', { key: photo.id, className: 'sk-photo' },
                el('img', { src: photo.thumb, alt: '', loading: 'lazy' }),
                position === 0 ? el('span', { className: 'sk-photo-cover' }, 'Cover') : null,
                heroId === photo.id ? el('span', { className: 'sk-photo-hero' }, 'Hero') : null,
                isWide(photo) && heroId !== photo.id && where !== NONE ? el('button', {
                    type: 'button', className: 'sk-photo-makehero', title: 'Use this landscape photo as the hero', onClick: function () { makeHero(photo.id); }
                }, 'Make hero') : null,
                el('div', { className: 'sk-photo-tools' },
                    el('button', {
                        type: 'button', title: 'Move earlier', 'aria-label': 'Move earlier',
                        disabled: position === 0, onClick: function () { shift(photo.id, -1); }
                    }, '‹'),
                    el('button', {
                        type: 'button', title: 'Move later', 'aria-label': 'Move later',
                        disabled: position === length - 1, onClick: function () { shift(photo.id, 1); }
                    }, '›'),
                    el('button', {
                        type: 'button', title: 'Make this the cover', 'aria-label': 'Make this the cover',
                        disabled: position === 0, onClick: function () { makeCover(photo.id); }
                    }, '★'),
                    el('button', {
                        type: 'button', title: 'Remove from this product', 'aria-label': 'Remove from this product',
                        onClick: function () { removePhoto(photo.id); }
                    }, '✕')
                ),
                moveSelect(photo, where)
            );
        }

        if (!loaded) {
            return el('div', { className: 'sk-photos', ref: panel }, message
                ? el('div', { className: 'notice notice-error inline' }, el('p', null, message.text))
                : el('p', null, 'Loading photos…'));
        }

        return el('div', { className: 'sk-photos', ref: panel },
            el('div', { className: 'sk-photos-head' },
                el('div', null,
                    el('h3', null, 'Photos and colours: ' + row.name),
                    el('p', { className: 'description' },
                        'Add all of the photos. They are sorted by the colour of the outfit and each colour gets its own button on the product page, loading only that colour’s photos. The first photo of a colour is its cover. Landscape (wide) photos are found automatically and the first one of each colour becomes the full-screen hero on the product page; use Make hero to choose a different one.')
                ),
                el('button', { type: 'button', className: 'button-link', onClick: props.onClose }, 'Close')
            ),

            el('div', {
                className: 'sk-dropzone' + (over ? ' is-over' : ''),
                onDragOver: function (event) { event.preventDefault(); setOver(true); },
                onDragLeave: function () { setOver(false); },
                onDrop: function (event) {
                    event.preventDefault();
                    setOver(false);
                    if (!busy) {
                        addFiles(event.dataTransfer.files);
                    }
                }
            },
                el('p', null, busy && progress ? progress : 'Drop photos here, or'),
                el('input', {
                    ref: input, type: 'file', multiple: true, accept: 'image/jpeg,image/png,image/webp', hidden: true,
                    onChange: function (event) {
                        addFiles(event.target.files);
                        event.target.value = '';
                    }
                }),
                el('button', {
                    type: 'button', className: 'button', disabled: busy,
                    onClick: function () { if (input.current) { input.current.click(); } }
                }, 'Choose photos')
            ),

            groups.length === 0 && general.length === 0
                ? el('p', { className: 'sk-empty' }, 'No photos yet.')
                : null,

            groups.map(function (group, index) {
                return el('section', { key: group.key, className: 'sk-colour' },
                    el('div', { className: 'sk-colour-head' },
                        el('input', {
                            type: 'color', className: 'sk-colour-dot', value: /^#[0-9a-f]{6}$/i.test(group.hex) ? group.hex : '#999999',
                            'aria-label': 'Shade of ' + group.name,
                            onChange: function (event) { patchGroup(index, { hex: event.target.value }); }
                        }),
                        el('input', {
                            type: 'text', className: 'sk-colour-name', value: group.name, maxLength: 60,
                            placeholder: 'Colour name', 'aria-label': 'Colour name',
                            onChange: function (event) { patchGroup(index, { name: event.target.value }); }
                        }),
                        el('span', { className: 'sk-colour-count' }, group.photos.length + ' photo' + (group.photos.length === 1 ? '' : 's')),
                        el('button', {
                            type: 'button', className: 'button-link sk-danger',
                            onClick: function () { removeGroup(index); }
                        }, 'Remove colour')
                    ),
                    group.photos.length > 0 && heroOf(group.photos) === null
                        ? el('p', { className: 'sk-hero-note' }, 'No landscape photo for this colour yet. The product page will open it on the cover photo over a soft blurred background. Add a wide photo to give it a full-screen hero.')
                        : null,
                    el('ul', { className: 'sk-photo-grid' }, group.photos.map(function (photo, position) {
                        return tile(photo, index, position, group.photos.length, heroOf(group.photos));
                    }))
                );
            }),

            general.length > 0
                ? el('section', { className: 'sk-colour sk-colour-none' },
                    el('div', { className: 'sk-colour-head' },
                        el('strong', null, 'No colour'),
                        el('span', { className: 'sk-colour-count' }, general.length + ' photo' + (general.length === 1 ? '' : 's') + ' · shown for every colour, after the colour’s own photos')),
                    el('ul', { className: 'sk-photo-grid' }, general.map(function (photo, position) {
                        return tile(photo, NONE, position, general.length);
                    })))
                : null,

            groups.length > 0 && onHand > 0 && (row.fulfilment_mode || 'stock') === 'stock'
                ? el('p', { className: 'description' }, onHand + ' piece(s) are in stock today. They stay with the first colour; stock for the other colours is added under Inventory.')
                : null,

            el('p', { className: 'sk-actions' },
                el('button', {
                    type: 'button', className: 'button button-primary', disabled: busy || !dirty, onClick: save
                }, busy && !progress ? 'Saving…' : 'Save photos and colours'),
                dirty ? el('span', { className: 'sk-pill sk-pill-warning' }, 'Not saved yet') : null
            ),
            message ? el('div', { className: 'notice notice-' + (message.tone === 'good' ? 'success' : 'error') + ' inline' },
                el('p', null, message.text)) : null
        );
    }

    window.storekeeperScreens = Object.assign(window.storekeeperScreens || {}, { ProductPhotos: ProductPhotos });
})(window.wp);
