<?php
/**
 * Shop mode: the same theme serves kuupsy.com (editorial) and shop.kuupsy.com
 * (the Store Keeper shop, a multisite subsite). On the shop, editorial links
 * point back to the main site, the shop home is the catalogue, and phones get
 * an app-style bottom tab bar.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/size-chart.php';

/** True on the shop subsite. */
function kp_is_shop(): bool
{
    return is_multisite() && !is_main_site();
}

/** A path on the main editorial site (or the URL itself, when already absolute). */
function kp_main_url(string $path = '/'): string
{
    if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, '#')) {
        return $path;
    }

    return is_multisite() ? get_home_url(get_main_site_id(), $path) : home_url($path);
}

/** A path on the shop; the main site when there is no shop subsite. */
function kp_shop_url(string $path = '/'): string
{
    static $id = null;

    if ($id === null) {
        $id = 0;
        if (is_multisite()) {
            $host = 'shop.' . (string) wp_parse_url(get_home_url(get_main_site_id()), PHP_URL_HOST);
            $site = get_site_by_path($host, '/');
            if ($site && $site->domain === $host) {
                $id = (int) $site->blog_id;
            }
        }
    }

    return $id ? get_home_url($id, $path) : home_url($path);
}

/** Items in the shopper's bag, 0 when the store is not running here. */
function kp_bag_count(): int
{
    if (!class_exists('\\StoreKeeper\\Commerce\\Storefront\\CartSession')) {
        return 0;
    }

    try {
        return \StoreKeeper\Commerce\Storefront\CartSession::count();
    } catch (\Throwable $e) {
        return 0;
    }
}

if (!kp_is_shop()) {
    return;
}

require_once __DIR__ . '/lookbook.php';

// The shop's home page is the catalogue.
add_filter('request', static function (array $vars): array {
    if ($vars === [] && class_exists('\\StoreKeeper\\Commerce\\Storefront\\Storefront')) {
        $vars[\StoreKeeper\Commerce\Storefront\Storefront::VIEW] = 'shop';
    }

    return $vars;
});

add_filter('body_class', static function (array $classes): array {
    $classes[] = 'kp-shop';

    return $classes;
});

add_action('wp_enqueue_scripts', static function (): void {
    $dir = get_template_directory();
    $uri = get_template_directory_uri();

    wp_enqueue_style(
        'kuupsy-shop',
        $uri . '/assets/css/kuupsy-shop.css',
        array_filter(['kuupsy-2026', wp_style_is('storekeeper-storefront', 'registered') ? 'storekeeper-storefront' : null]),
        (string) filemtime($dir . '/assets/css/kuupsy-shop.css')
    );
    wp_enqueue_script(
        'kuupsy-shop',
        $uri . '/assets/js/kuupsy-shop.js',
        [],
        (string) filemtime($dir . '/assets/js/kuupsy-shop.js'),
        true
    );
}, 30);

// The hero slider is on the shop home and collection pages only.
add_action('wp_enqueue_scripts', static function (): void {
    if (!in_array((string) get_query_var('sk_view'), ['shop', 'category'], true)) {
        return;
    }
    $dir = get_template_directory();
    $uri = get_template_directory_uri();

    wp_enqueue_style('kuupsy-hero', $uri . '/assets/css/kuupsy-hero.css', ['kuupsy-shop'], (string) filemtime($dir . '/assets/css/kuupsy-hero.css'));
    wp_enqueue_script('kuupsy-hero', $uri . '/assets/js/kuupsy-hero.js', [], (string) filemtime($dir . '/assets/js/kuupsy-hero.js'), true);
}, 40);

// Product page layout.
add_action('wp_enqueue_scripts', static function (): void {
    if ((string) get_query_var('sk_view') !== 'product') {
        return;
    }
    $dir = get_template_directory();
    $uri = get_template_directory_uri();

    wp_enqueue_style('kuupsy-product', $uri . '/assets/css/kuupsy-product.css', ['kuupsy-shop'], (string) filemtime($dir . '/assets/css/kuupsy-product.css'));
    wp_enqueue_script('kuupsy-product', $uri . '/assets/js/kuupsy-product.js', [], (string) filemtime($dir . '/assets/js/kuupsy-product.js'), true);
}, 40);

// Bottom tab bar (phones) and the search sheet it opens.
add_action('wp_footer', static function (): void {
    $view = (string) get_query_var('sk_view');
    $count = kp_bag_count();
    $tabs = [
        ['home', kp_main_url('/'), 'Kuupsy', false],
        ['shop', kp_shop_url('/'), 'Shop', in_array($view, ['shop', 'category', 'product'], true)],
        ['search', kp_shop_url('/') . '#search', 'Search', false],
        ['bag', kp_shop_url('/cart/'), 'Bag', in_array($view, ['cart', 'checkout'], true)],
        ['account', kp_shop_url('/account/'), 'Account', in_array($view, ['account', 'signin', 'register'], true)],
    ];
    $icons = [
        'home' => '<path d="M4 11.5 12 5l8 6.5V20a1 1 0 0 1-1 1h-4.5v-6h-5v6H5a1 1 0 0 1-1-1z"/>',
        'shop' => '<path d="M5 8h14l-1.2 11.2a1 1 0 0 1-1 .8H7.2a1 1 0 0 1-1-.8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/>',
        'bag' => '<path d="M6 7h12l1 13H5z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/>',
        'account' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c1.2-3.6 4-5.5 7-5.5s5.8 1.9 7 5.5"/>',
    ];
    ?>
    <nav class="kp-tabbar" aria-label="Shop">
        <?php foreach ($tabs as [$key, $url, $label, $current]) : ?>
            <a class="kp-tab kp-tab--<?php echo esc_attr($key); ?>" href="<?php echo esc_url($url); ?>"<?php echo $current ? ' aria-current="page"' : ''; ?><?php echo $key === 'search' ? ' data-kp-search-open' : ''; ?>>
                <span class="kp-tab__icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><?php echo $icons[$key]; // phpcs:ignore WordPress.Security.EscapeOutput ?></svg>
                    <?php if ($key === 'bag' && $count > 0) : ?>
                        <span class="kp-tab__count" aria-label="<?php echo esc_attr($count . ' in bag'); ?>"><?php echo esc_html((string) $count); ?></span>
                    <?php endif; ?>
                </span>
                <span class="kp-tab__label"><?php echo esc_html($label); ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="kp-search" id="kp-search" hidden>
        <form class="kp-search__form" role="search" method="get" action="<?php echo esc_url(kp_shop_url('/')); ?>">
            <label class="screen-reader-text" for="kp-search-q">Search the shop</label>
            <input id="kp-search-q" type="search" name="q" placeholder="Search dresses, bridal, ankara…" autocomplete="off" enterkeyhint="search" />
            <button type="button" class="kp-search__close" data-kp-search-close aria-label="Close search">Cancel</button>
        </form>
    </div>
    <?php
});

// Store Keeper copy in the house voice.
add_filter('storekeeper_add_to_cart_label', static fn (): string => 'Add to bag');

// Bespoke pieces open the fitting booking, the same flow as the main site.
add_filter('storekeeper_bespoke_cta', static function (): string {
    return '<button type="button" class="skf-button" data-booking-trigger data-division="Bespoke">Book a consultation</button>';
});
