<?php
/**
 * The shop's Lookbook: /lookbook/ on shop.kuupsy.com.
 *
 * Each look is one editorial photo with the pieces worn in it. Looks are made at
 * Appearance → Lookbook (a photo, a title, and the products). Until the first
 * look is saved, the page builds one look per collection from the shop's own
 * photos so it is never empty.
 *
 * Loaded from shop-mode.php on the shop only.
 */

defined('ABSPATH') || exit;

const KP_LOOKBOOK_OPTION = 'kp_lookbook';

/** @return array<int,array{title:string,kicker:string,image_id:int,products:array<int,int>}> */
function kp_lookbook_saved(): array
{
    $saved = get_option(KP_LOOKBOOK_OPTION, []);
    $out = [];
    foreach (is_array($saved) ? $saved : [] as $look) {
        if (!is_array($look)) {
            continue;
        }
        $out[] = [
            'title' => (string) ($look['title'] ?? ''),
            'kicker' => (string) ($look['kicker'] ?? ''),
            'image_id' => (int) ($look['image_id'] ?? 0),
            'products' => array_values(array_filter(array_map('intval', (array) ($look['products'] ?? [])))),
        ];
    }

    return $out;
}

/** @return array{src:string,srcset:string,alt:string,w:int,h:int}|null */
function kp_lookbook_image(int $id): ?array
{
    $src = $id > 0 ? wp_get_attachment_image_src($id, 'full') : false;
    if (!$src) {
        return null;
    }
    $srcset = wp_get_attachment_image_srcset($id, 'full');

    return [
        'src' => (string) $src[0],
        'srcset' => is_string($srcset) ? $srcset : '',
        'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true),
        'w' => (int) $src[1],
        'h' => (int) $src[2],
    ];
}

/** Every product card in the shop, keyed by product id. @return array<int,array<string,mixed>> */
function kp_lookbook_products(): array
{
    if (!class_exists('\\StoreKeeper\\Commerce\\Storefront\\Storefront')) {
        return [];
    }
    try {
        $items = \StoreKeeper\Commerce\Storefront\Storefront::view()->grid('', null, 1, 200)['items'];
    } catch (\Throwable $e) {
        return [];
    }
    $byId = [];
    foreach ($items as $card) {
        $byId[(int) $card['id']] = $card;
    }

    return $byId;
}

/**
 * Looks ready to show.
 *
 * @return array<int,array{title:string,kicker:string,image:array<string,mixed>|null,pieces:array<int,array<string,mixed>>}>
 */
function kp_lookbook_looks(): array
{
    $cards = kp_lookbook_products();
    $looks = [];

    foreach (kp_lookbook_saved() as $saved) {
        $pieces = [];
        foreach ($saved['products'] as $id) {
            if (isset($cards[$id])) {
                $pieces[] = $cards[$id];
            }
        }
        $image = kp_lookbook_image($saved['image_id']);
        if ($image === null && $pieces === []) {
            continue;
        }
        $looks[] = ['title' => $saved['title'], 'kicker' => $saved['kicker'], 'image' => $image, 'pieces' => $pieces];
    }

    if ($looks !== [] || $cards === []) {
        return $looks;
    }

    // No looks yet: one per collection, in the collection's own photos.
    $view = \StoreKeeper\Commerce\Storefront\Storefront::view();
    foreach ($view->categories() as $collection) {
        if ((int) $collection['count'] < 1) {
            continue;
        }
        $pieces = array_slice($view->grid('', (int) $collection['id'], 1, 8)['items'], 0, 8);
        $image = null;
        $fallback = null;
        foreach (array_slice($pieces, 0, 4) as $card) {
            $detail = $view->product(basename(rtrim((string) wp_parse_url((string) $card['url'], PHP_URL_PATH), '/')));
            foreach ($detail['gallery'] ?? [] as $photo) {
                $fallback ??= $photo;
                if ((int) $photo['width'] > (int) $photo['height']) {
                    $image = $photo;
                    break 2;
                }
            }
        }
        $image ??= $fallback;
        if ($image !== null) {
            $image = ['src' => $image['src'], 'srcset' => $image['srcset'], 'alt' => (string) $image['alt'], 'w' => (int) $image['width'], 'h' => (int) $image['height']];
        }
        $looks[] = ['title' => (string) $collection['name'], 'kicker' => 'The collection', 'image' => $image, 'pieces' => $pieces];
    }

    return $looks;
}

// ------------------------------------------------------------------ the page

/** True on /lookbook/. */
function kp_is_lookbook(): bool
{
    $path = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    $base = trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = trim(substr($path, strlen($base)), '/');
    }

    return $path === 'lookbook';
}

add_filter('body_class', static function (array $classes): array {
    if (kp_is_lookbook()) {
        $classes[] = 'kp-lookbook-page';
        $classes = array_diff($classes, ['error404']);
    }

    return $classes;
}, 20);

add_action('template_redirect', static function (): void {
    if (!kp_is_lookbook()) {
        return;
    }
    status_header(200);
    global $wp_query;
    if ($wp_query instanceof \WP_Query) {
        $wp_query->is_404 = false;
    }
    require get_template_directory() . '/lookbook.php';
    exit;
}, 1);

add_filter('pre_get_document_title', static function ($title) {
    return kp_is_lookbook() ? 'Lookbook – ' . get_bloginfo('name') : $title;
});

add_action('wp_enqueue_scripts', static function (): void {
    if (!kp_is_lookbook()) {
        return;
    }
    $dir = get_template_directory();
    $uri = get_template_directory_uri();
    wp_enqueue_style('kuupsy-lookbook', $uri . '/assets/css/kuupsy-lookbook.css', ['kuupsy-shop'], (string) filemtime($dir . '/assets/css/kuupsy-lookbook.css'));
    wp_enqueue_script('kuupsy-lookbook', $uri . '/assets/js/kuupsy-lookbook.js', [], (string) filemtime($dir . '/assets/js/kuupsy-lookbook.js'), true);
}, 40);

// --------------------------------------------------------------------- admin

add_action('admin_menu', static function (): void {
    add_theme_page('Lookbook', 'Lookbook', 'manage_options', 'kp-lookbook', 'kp_lookbook_admin');
});

add_action('admin_enqueue_scripts', static function (string $hook): void {
    if ($hook === 'appearance_page_kp-lookbook') {
        wp_enqueue_media();
    }
});

function kp_lookbook_admin(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice = '';
    if (isset($_POST['kp_lookbook_save']) && check_admin_referer('kp_lookbook')) {
        $clean = [];
        foreach ((array) ($_POST['look'] ?? []) as $look) {
            if (!is_array($look)) {
                continue;
            }
            $entry = [
                'title' => sanitize_text_field(wp_unslash((string) ($look['title'] ?? ''))),
                'kicker' => sanitize_text_field(wp_unslash((string) ($look['kicker'] ?? ''))),
                'image_id' => (int) ($look['image_id'] ?? 0),
                'products' => array_values(array_unique(array_filter(array_map('intval', (array) ($look['products'] ?? []))))),
            ];
            if ($entry['image_id'] > 0 || $entry['products'] !== []) {
                $clean[] = $entry;
            }
        }
        update_option(KP_LOOKBOOK_OPTION, $clean, false);
        $notice = $clean === []
            ? 'Saved. With no looks, the page builds one look per collection from your product photos.'
            : 'Saved. The Lookbook page is updated.';
    }

    $looks = kp_lookbook_saved();
    $products = kp_lookbook_products();
    $url = kp_shop_url('/lookbook/');
    ?>
    <div class="wrap">
        <h1>Lookbook</h1>
        <?php if ($notice !== '') : ?><div class="notice notice-success"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
        <p>Each look is one wide, editorial photo with the pieces worn in it. Customers see the photo full screen, then slide through the pieces and tap one to open it. <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">View the Lookbook</a></p>
        <?php if ($looks === []) : ?>
            <p><em>No looks yet, so the page is showing one look per collection, built from your product photos. Add a look below to take over.</em></p>
        <?php endif; ?>

        <form method="post" id="kp-lb-form">
            <?php wp_nonce_field('kp_lookbook'); ?>
            <div id="kp-lb-list"></div>
            <p>
                <button type="button" class="button" id="kp-lb-add">Add a look</button>
                <button type="submit" class="button button-primary" name="kp_lookbook_save" value="1">Save lookbook</button>
            </p>
        </form>
    </div>

    <style>
        .kp-lb-look { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 16px; margin: 0 0 16px; max-width: 980px; display: grid; grid-template-columns: 240px 1fr; gap: 20px; }
        .kp-lb-photo { aspect-ratio: 16 / 10; background: #f0f0f1 center / cover no-repeat; border-radius: 6px; display: grid; place-items: center; color: #646970; font-size: 12px; }
        .kp-lb-fields label { display: block; font-weight: 600; margin: 0 0 4px; }
        .kp-lb-fields input[type=text] { width: 100%; max-width: 420px; margin: 0 0 10px; }
        .kp-lb-products { max-height: 190px; overflow: auto; border: 1px solid #dcdcde; border-radius: 6px; padding: 8px 10px; columns: 2; column-gap: 20px; }
        .kp-lb-products label { display: block; font-weight: 400; margin: 0 0 4px; break-inside: avoid; }
        .kp-lb-bar { grid-column: 1 / -1; display: flex; gap: 8px; justify-content: flex-end; }
        .kp-lb-bar .remove { color: #b32d2e; }
        @media (max-width: 700px) { .kp-lb-look { grid-template-columns: 1fr; } .kp-lb-products { columns: 1; } }
    </style>
    <script>
    (function () {
        var looks = <?php echo wp_json_encode(array_map(static function (array $look): array {
            $img = $look['image_id'] > 0 ? wp_get_attachment_image_url($look['image_id'], 'medium') : '';
            $look['thumb'] = $img ? (string) $img : '';
            return $look;
        }, $looks)); ?>;
        var products = <?php echo wp_json_encode(array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'name' => (string) $c['name']], array_values($products))); ?>;
        var list = document.getElementById('kp-lb-list');

        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML.replace(/"/g, '&quot;'); }

        function render() {
            list.innerHTML = '';
            looks.forEach(function (look, i) {
                var box = document.createElement('div');
                box.className = 'kp-lb-look';
                var checks = products.map(function (p) {
                    var on = (look.products || []).indexOf(p.id) !== -1;
                    return '<label><input type="checkbox" name="look[' + i + '][products][]" value="' + p.id + '"' + (on ? ' checked' : '') + '> ' + esc(p.name) + '</label>';
                }).join('') || '<em>No products yet.</em>';
                box.innerHTML =
                    '<div><div class="kp-lb-photo" style="' + (look.thumb ? 'background-image:url(' + esc(look.thumb) + ')' : '') + '">' + (look.thumb ? '' : 'No photo yet') + '</div>' +
                    '<p><button type="button" class="button" data-pick>' + (look.thumb ? 'Change photo' : 'Choose photo') + '</button></p>' +
                    '<input type="hidden" name="look[' + i + '][image_id]" value="' + (look.image_id || 0) + '"></div>' +
                    '<div class="kp-lb-fields"><label>Title</label><input type="text" name="look[' + i + '][title]" value="' + esc(look.title) + '" placeholder="e.g. The Wedding Guest">' +
                    '<label>Small line above the title</label><input type="text" name="look[' + i + '][kicker]" value="' + esc(look.kicker) + '" placeholder="e.g. Look 01">' +
                    '<label>Pieces in this look</label><div class="kp-lb-products">' + checks + '</div></div>' +
                    '<div class="kp-lb-bar"><button type="button" class="button" data-up' + (i === 0 ? ' disabled' : '') + '>Move up</button>' +
                    '<button type="button" class="button" data-down' + (i === looks.length - 1 ? ' disabled' : '') + '>Move down</button>' +
                    '<button type="button" class="button-link remove" data-remove>Remove look</button></div>';
                box.querySelector('[data-pick]').addEventListener('click', function () { pick(i); });
                box.querySelector('[data-remove]').addEventListener('click', function () { sync(); looks.splice(i, 1); render(); });
                box.querySelector('[data-up]').addEventListener('click', function () { sync(); looks.splice(i - 1, 0, looks.splice(i, 1)[0]); render(); });
                box.querySelector('[data-down]').addEventListener('click', function () { sync(); looks.splice(i + 1, 0, looks.splice(i, 1)[0]); render(); });
                list.appendChild(box);
            });
        }

        // Keep what has been typed or ticked before the list is redrawn.
        function sync() {
            [].forEach.call(list.children, function (box, i) {
                if (!looks[i]) { return; }
                looks[i].title = box.querySelector('input[name$="[title]"]').value;
                looks[i].kicker = box.querySelector('input[name$="[kicker]"]').value;
                looks[i].products = [].map.call(box.querySelectorAll('input[type=checkbox]:checked'), function (c) { return parseInt(c.value, 10); });
            });
        }

        function pick(i) {
            sync();
            var frame = wp.media({ title: 'Choose the look photo', library: { type: 'image' }, multiple: false });
            frame.on('select', function () {
                var a = frame.state().get('selection').first().toJSON();
                looks[i].image_id = a.id;
                looks[i].thumb = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
                render();
            });
            frame.open();
        }

        document.getElementById('kp-lb-add').addEventListener('click', function () {
            sync();
            looks.push({ title: '', kicker: 'Look ' + ('0' + (looks.length + 1)).slice(-2), image_id: 0, thumb: '', products: [] });
            render();
        });
        render();
    })();
    </script>
    <?php
}
