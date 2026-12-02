/**
 * Colour detection for product photos (admin only).
 *
 * Reads the main colour of the garment in a photo, names it, and groups photos
 * of the same colour together. Pure functions over RGBA pixel arrays, so the
 * same code runs in the browser (canvas pixels) and under node (tests).
 *
 * How a photo is read:
 *  - the studio backdrop is found from the picture's border and ignored;
 *  - pixels near the middle count more than pixels at the edge;
 *  - skin-like tones count less (a model's arms must not decide the colour);
 *  - the largest colour cluster that remains is the garment.
 */
(function (root, factory) {
    var api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    }
    root.SKColour = api;
}(typeof window !== 'undefined' ? window : this, function () {
    'use strict';

    // A fashion palette: names a customer would say, not a technical list.
    var PALETTE = [
        ['White', '#F7F7F5'], ['Ivory', '#F2EBDD'], ['Cream', '#EADFC8'], ['Champagne', '#E2CFA8'],
        ['Beige', '#D5BFA0'], ['Nude', '#D9B79F'], ['Sand', '#C8AE86'], ['Camel', '#B98B54'],
        ['Tan', '#A47A4F'], ['Brown', '#6B4530'], ['Chocolate', '#3E2A22'],
        ['Gold', '#C9A24B'], ['Mustard', '#C69A1E'], ['Yellow', '#EBCB3A'], ['Lemon', '#F2E27A'],
        ['Orange', '#E0752B'], ['Rust', '#A8502B'], ['Terracotta', '#B96A4B'], ['Coral', '#EE7B6B'],
        ['Peach', '#F2B79A'], ['Blush', '#EBC6C3'], ['Pink', '#E88CA4'], ['Hot pink', '#D93A86'],
        ['Fuchsia', '#B8206F'], ['Rose', '#C98A8A'], ['Red', '#C42B2B'], ['Crimson', '#8F1B2E'],
        ['Burgundy', '#5E1A2B'], ['Wine', '#6D2438'], ['Purple', '#6B3A8A'], ['Lilac', '#B79AD0'],
        ['Lavender', '#CFC3E3'], ['Plum', '#4E2650'], ['Navy', '#1C2A4D'], ['Royal blue', '#2A4FA8'],
        ['Blue', '#3F78C4'], ['Sky blue', '#8DB9E3'], ['Baby blue', '#BCD6EC'], ['Teal', '#1E7C7A'],
        ['Turquoise', '#35B2B0'], ['Mint', '#A8D8C0'], ['Sage', '#94A68A'], ['Olive', '#707A3A'],
        ['Green', '#3D8A47'], ['Emerald', '#0B6B4D'], ['Forest green', '#1F4A33'],
        ['Silver', '#C3C5C8'], ['Grey', '#8A8C90'], ['Charcoal', '#43464B'], ['Black', '#16161A']
    ];

    function hexToRgb(hex) {
        var n = parseInt(hex.slice(1), 16);
        return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    }

    function rgbToHex(r, g, b) {
        function part(v) {
            v = Math.max(0, Math.min(255, Math.round(v)));
            return (v < 16 ? '0' : '') + v.toString(16);
        }
        return '#' + part(r) + part(g) + part(b);
    }

    function srgbToLinear(c) {
        c = c / 255;
        return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    }

    function rgbToLab(r, g, b) {
        var lr = srgbToLinear(r), lg = srgbToLinear(g), lb = srgbToLinear(b);
        var x = (lr * 0.4124564 + lg * 0.3575761 + lb * 0.1804375) / 0.95047;
        var y = lr * 0.2126729 + lg * 0.7151522 + lb * 0.0721750;
        var z = (lr * 0.0193339 + lg * 0.1191920 + lb * 0.9503041) / 1.08883;
        function f(t) {
            return t > 0.008856 ? Math.cbrt(t) : 7.787 * t + 16 / 116;
        }
        var fx = f(x), fy = f(y), fz = f(z);
        return [116 * fy - 16, 500 * (fx - fy), 200 * (fy - fz)];
    }

    function distance(a, b) {
        var dl = a[0] - b[0], da = a[1] - b[1], db = a[2] - b[2];
        return Math.sqrt(dl * dl + da * da + db * db);
    }

    var PALETTE_LAB = PALETTE.map(function (entry) {
        var rgb = hexToRgb(entry[1]);
        return rgbToLab(rgb[0], rgb[1], rgb[2]);
    });

    /** The nearest named colour for a hex value. */
    function nameFor(hex) {
        var rgb = hexToRgb(hex);
        var lab = rgbToLab(rgb[0], rgb[1], rgb[2]);
        var best = 0;
        var bestDistance = Infinity;
        for (var i = 0; i < PALETTE_LAB.length; i++) {
            var d = distance(lab, PALETTE_LAB[i]);
            if (d < bestDistance) {
                bestDistance = d;
                best = i;
            }
        }
        return PALETTE[best][0];
    }

    function isSkin(r, g, b) {
        var max = Math.max(r, g, b), min = Math.min(r, g, b);
        if (max === 0) {
            return false;
        }
        var s = (max - min) / max;
        var v = max / 255;
        var h;
        var d = max - min;
        if (d === 0) {
            return false;
        }
        if (max === r) {
            h = ((g - b) / d) % 6;
        } else if (max === g) {
            h = (b - r) / d + 2;
        } else {
            h = (r - g) / d + 4;
        }
        h = h * 60;
        if (h < 0) {
            h += 360;
        }
        return h >= 8 && h <= 42 && s >= 0.18 && s <= 0.62 && v >= 0.32;
    }

    /**
     * @param {Uint8ClampedArray|number[]} data RGBA pixels, row by row
     * @returns {{hex:string,name:string,lab:number[],rgb:number[],confidence:number}}
     */
    function analyse(data, width, height) {
        // Sample on a grid of about 70 x 70 points: plenty for one dominant colour.
        var stepX = Math.max(1, Math.floor(width / 70));
        var stepY = Math.max(1, Math.floor(height / 70));
        var samples = [];

        for (var y = 0; y < height; y += stepY) {
            for (var x = 0; x < width; x += stepX) {
                var i = (y * width + x) * 4;
                if (data[i + 3] < 200) {
                    continue;
                }
                samples.push({
                    r: data[i], g: data[i + 1], b: data[i + 2],
                    nx: width > 1 ? (x / (width - 1)) * 2 - 1 : 0,
                    ny: height > 1 ? (y / (height - 1)) * 2 - 1 : 0
                });
            }
        }

        if (samples.length === 0) {
            return { hex: '#8A8C90', name: 'Grey', lab: rgbToLab(138, 140, 144), rgb: [138, 140, 144], confidence: 0 };
        }

        samples.forEach(function (s) {
            s.lab = rgbToLab(s.r, s.g, s.b);
        });

        // The backdrop: the picture's outer ring, if it is one flat colour.
        var ring = samples.filter(function (s) {
            return Math.abs(s.nx) > 0.9 || Math.abs(s.ny) > 0.9;
        });
        var backdrop = null;
        if (ring.length > 8) {
            var mean = [0, 0, 0];
            ring.forEach(function (s) {
                mean[0] += s.lab[0]; mean[1] += s.lab[1]; mean[2] += s.lab[2];
            });
            mean = mean.map(function (v) { return v / ring.length; });
            var spread = 0;
            ring.forEach(function (s) {
                spread += distance(s.lab, mean);
            });
            spread /= ring.length;
            if (spread < 14) {
                backdrop = mean;
            }
        }

        var weighted = [];
        var total = 0;
        samples.forEach(function (s) {
            var w = Math.exp(-((s.nx * s.nx) / 0.55 + (s.ny * s.ny) / 0.9));
            var chroma = Math.sqrt(s.lab[1] * s.lab[1] + s.lab[2] * s.lab[2]);
            w *= 0.6 + Math.min(chroma, 60) / 60;
            if (backdrop && distance(s.lab, backdrop) < 12) {
                w *= 0.04;
            }
            if (isSkin(s.r, s.g, s.b)) {
                w *= 0.25;
            }
            if (s.lab[0] < 5 || s.lab[0] > 98.5) {
                w *= 0.4;
            }
            s.w = w;
            total += w;
            weighted.push(s);
        });

        // Weighted k-means in Lab, started from spread-out lightness values.
        var k = 5;
        var sorted = weighted.slice().sort(function (a, b) { return a.lab[0] - b.lab[0]; });
        var centres = [];
        for (var c = 0; c < k; c++) {
            centres.push(sorted[Math.floor((c + 0.5) * sorted.length / k)].lab.slice());
        }

        var groups;
        for (var iteration = 0; iteration < 10; iteration++) {
            groups = centres.map(function () {
                return { w: 0, l: 0, a: 0, b: 0, r: 0, g: 0, bl: 0 };
            });
            weighted.forEach(function (s) {
                var nearest = 0, nearestDistance = Infinity;
                for (var j = 0; j < centres.length; j++) {
                    var d = distance(s.lab, centres[j]);
                    if (d < nearestDistance) {
                        nearestDistance = d;
                        nearest = j;
                    }
                }
                var group = groups[nearest];
                group.w += s.w;
                group.l += s.lab[0] * s.w; group.a += s.lab[1] * s.w; group.b += s.lab[2] * s.w;
                group.r += s.r * s.w; group.g += s.g * s.w; group.bl += s.b * s.w;
            });
            groups.forEach(function (group, j) {
                if (group.w > 0) {
                    centres[j] = [group.l / group.w, group.a / group.w, group.b / group.w];
                }
            });
        }

        var top = groups[0];
        groups.forEach(function (group) {
            if (group.w > top.w) {
                top = group;
            }
        });

        var hex = rgbToHex(top.r / top.w, top.g / top.w, top.bl / top.w);

        return {
            hex: hex,
            name: nameFor(hex),
            lab: rgbToLab(top.r / top.w, top.g / top.w, top.bl / top.w),
            rgb: [top.r / top.w, top.g / top.w, top.bl / top.w],
            confidence: total > 0 ? top.w / total : 0
        };
    }

    /**
     * Group photos of one colour together. Each item needs `lab`; the result is a
     * list of { name, hex, items } with unique names ("Red", "Red 2").
     */
    function groupByColour(items, threshold) {
        threshold = threshold || 17;
        var groups = [];

        items.forEach(function (item) {
            var best = null;
            var bestDistance = Infinity;
            groups.forEach(function (group) {
                var d = distance(item.lab, group.lab);
                if (d < bestDistance) {
                    bestDistance = d;
                    best = group;
                }
            });

            if (best && bestDistance <= threshold) {
                best.items.push(item);
                var n = best.items.length;
                best.lab = best.lab.map(function (v, index) {
                    return v + (item.lab[index] - v) / n;
                });
                best.rgb = best.rgb.map(function (v, index) {
                    return v + (item.rgb[index] - v) / n;
                });
            } else {
                groups.push({ lab: item.lab.slice(), rgb: item.rgb.slice(), items: [item] });
            }
        });

        var used = {};
        return groups.map(function (group) {
            var hex = rgbToHex(group.rgb[0], group.rgb[1], group.rgb[2]);
            var base = nameFor(hex);
            used[base] = (used[base] || 0) + 1;
            return {
                name: used[base] === 1 ? base : base + ' ' + used[base],
                hex: hex,
                items: group.items
            };
        });
    }

    return {
        analyse: analyse,
        groupByColour: groupByColour,
        nameFor: nameFor,
        hexToRgb: hexToRgb,
        rgbToHex: rgbToHex,
        rgbToLab: rgbToLab,
        distance: distance
    };
}));
