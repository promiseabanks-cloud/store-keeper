'use strict';

// Synthetic "photos": a model-shaped dress on a studio backdrop, so detection is
// tested on the situations that fool naive averaging (backdrop, skin, hair).
const assert = require('assert');
const C = require('../../assets/admin/colour-detect.js');

function photo(w, h, backdrop, dress, opts) {
    opts = opts || {};
    const data = new Uint8ClampedArray(w * h * 4);
    const skin = [224, 172, 140];
    const hair = [30, 22, 20];
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const i = (y * w + x) * 4;
            let c = backdrop;
            const nx = x / w, ny = y / h;
            // head and hair
            if (Math.hypot(nx - 0.5, (ny - 0.12) * 1.6) < 0.08) c = nx < 0.5 && ny < 0.1 ? hair : skin;
            // arms
            if (ny > 0.22 && ny < 0.5 && (Math.abs(nx - 0.3) < 0.04 || Math.abs(nx - 0.7) < 0.04)) c = skin;
            // dress: a wide trapezoid
            const half = 0.12 + (ny - 0.2) * 0.35;
            if (ny > 0.2 && ny < 0.95 && Math.abs(nx - 0.5) < half && !(ny < 0.5 && Math.abs(nx - 0.5) > 0.1 && (Math.abs(nx - 0.3) < 0.04 || Math.abs(nx - 0.7) < 0.04))) c = dress;
            // a little noise so it is not perfectly flat
            const n = ((x * 7 + y * 13) % 9) - 4;
            data[i] = Math.max(0, Math.min(255, c[0] + n));
            data[i + 1] = Math.max(0, Math.min(255, c[1] + n));
            data[i + 2] = Math.max(0, Math.min(255, c[2] + n));
            data[i + 3] = 255;
        }
    }
    return data;
}

const W = 240, H = 360;
const cases = [
    ['red on white', [247, 247, 247], [196, 43, 43], ['Red', 'Crimson']],
    ['emerald on grey', [200, 200, 204], [11, 107, 77], ['Emerald', 'Forest green', 'Green']],
    ['ivory on beige', [214, 200, 178], [242, 235, 221], ['Ivory', 'White', 'Cream']],
    ['navy on cream', [238, 228, 210], [28, 42, 77], ['Navy']],
    ['black on pale', [235, 235, 235], [22, 22, 26], ['Black', 'Charcoal']],
    ['hot pink on white', [250, 250, 250], [217, 58, 134], ['Hot pink', 'Fuchsia', 'Pink']],
    ['mustard on dark', [40, 40, 44], [198, 154, 30], ['Mustard', 'Gold']],
    ['camel on white (skin-like garment)', [250, 250, 250], [185, 139, 84], ['Camel', 'Tan', 'Sand']]
];

cases.forEach(function (row) {
    const result = C.analyse(photo(W, H, row[1], row[2]), W, H);
    assert.ok(row[3].indexOf(result.name) !== -1, row[0] + ': got ' + result.name + ' ' + result.hex + ', wanted one of ' + row[3].join('/'));
    console.log('ok  ' + row[0] + ' -> ' + result.name + ' ' + result.hex);
});

// Grouping: several shots per colour land in one group each.
const shots = [
    [[247, 247, 247], [196, 43, 43]], [[200, 200, 200], [190, 40, 46]], [[230, 220, 210], [200, 48, 40]],
    [[247, 247, 247], [11, 107, 77]], [[210, 210, 214], [14, 100, 80]],
    [[238, 228, 210], [28, 42, 77]]
].map(function (row) {
    const r = C.analyse(photo(W, H, row[0], row[1]), W, H);
    return { lab: r.lab, rgb: r.rgb };
});
const groups = C.groupByColour(shots);
assert.strictEqual(groups.length, 3, 'expected 3 colour groups, got ' + groups.map(function (g) { return g.name; }).join(','));
assert.deepStrictEqual(groups.map(function (g) { return g.items.length; }), [3, 2, 1]);
console.log('ok  grouping -> ' + groups.map(function (g) { return g.name + '(' + g.items.length + ')'; }).join(', '));

// Two different shades that map to the same name get unique names.
const twoReds = C.groupByColour([
    { lab: C.rgbToLab(196, 43, 43), rgb: [196, 43, 43] },
    { lab: C.rgbToLab(240, 120, 120), rgb: [240, 120, 120] }
], 10);
assert.strictEqual(new Set(twoReds.map(function (g) { return g.name; })).size, twoReds.length);
console.log('ok  unique names -> ' + twoReds.map(function (g) { return g.name; }).join(', '));
