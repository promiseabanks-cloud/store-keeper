<!DOCTYPE html>
<html <?php language_attributes(); ?> class="no-js">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, viewport-fit=cover">
    <meta name="theme-color" content="#121212">
    <link rel="profile" href="https://gmpg.org/xfn/11">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#primary">Skip to content</a>
<?php
$theme_img = get_template_directory_uri() . '/assets/images/';
$kp_cur = trailingslashit((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
// Menu groups: [label, [[path, label, description, booking?], ...]]. One list feeds desktop and mobile.
$kp_groups = [
    ['Collections', [
        ['/ready-to-wear/', 'Ready-to-Wear', 'Shop the collection'],
        ['/bespoke/',       'Bespoke',       'Made around you'],
        ['/bridal/',        'Bridal',        'Haute and traditional'],
        [kp_shop_url('/lookbook/'), 'Lookbook', 'Looks and the pieces in them'],
        ['#book',           'Book a Fitting', 'Start your bespoke piece', true],
    ]],
    ['The House', [
        ['/our-story/',      'Our Story',      'The house and the woman it dresses'],
        ['/previous-works/', 'Previous Works', 'The archive'],
        ['/journal/',        'Journal',        'Notes and stories'],
    ]],
    ['', [
        ['/fashion-training/', 'Fashion Training', 'Learn to create'],
        ['/contact/',          'Contact',          'Start a conversation'],
    ]],
];
$kp_label = get_bloginfo('name');
foreach ($kp_groups as $g) { foreach ($g[1] as $m) { if ($kp_cur === $m[0]) { $kp_label = $m[1]; } } }
if ($kp_cur === '/') { $kp_label = 'Home'; }
if ($kp_label === get_bloginfo('name') && is_singular()) { $kp_label = get_the_title(); }
$kp_is = function ($path) use ($kp_cur) {
    return $kp_cur === $path ? ' aria-current="page"' : '';
};
$kp_link = function ($m, $class = '') use ($kp_is) {
    if (!empty($m[3])) {
        return '<button type="button" class="' . esc_attr(trim($class . ' is-booking')) . '" data-booking-trigger data-division="Bespoke">';
    }
    return '<a class="' . esc_attr($class) . '" href="' . esc_url(kp_main_url($m[0])) . '"' . $kp_is($m[0]) . '>';
};
$kp_end = function ($m) { return !empty($m[3]) ? '</button>' : '</a>'; };
$kp_group_current = function ($g) use ($kp_cur) {
    foreach ($g[1] as $m) { if ($kp_cur === $m[0]) { return true; } }
    return false;
};
?>

<?php
$kp_cats = [];
if (kp_is_shop() && class_exists('\\StoreKeeper\\Commerce\\Storefront\\Storefront')) {
    try {
        $kp_cats = \StoreKeeper\Commerce\Storefront\Storefront::view()->categories();
    } catch (\Throwable $e) {
        $kp_cats = [];
    }
}
$kp_bag = kp_is_shop() ? kp_bag_count() : 0;
?>
<?php if (kp_is_shop()) : ?>
<!-- Shop header: wordmark centred, menu left, search and bag right -->
<header class="kp-shophead" id="masthead" data-island>
    <div class="kp-shophead__bar">
        <div class="kp-shophead__left">
            <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="mobile-menu" aria-label="<?php esc_attr_e('Open menu', 'kuupsy-atelier'); ?>">
                <span class="nav-toggle-icon" aria-hidden="true"><i></i><i></i></span>
            </button>
            <nav class="kp-shophead__nav" aria-label="<?php esc_attr_e('Shop navigation', 'kuupsy-atelier'); ?>">
                <a href="<?php echo esc_url(kp_shop_url('/')); ?>">All Pieces</a>
                <?php foreach (array_slice($kp_cats, 0, 4) as $c) : ?>
                    <a href="<?php echo esc_url($c['url']); ?>"><?php echo esc_html($c['name']); ?></a>
                <?php endforeach; ?>
                <a href="<?php echo esc_url(kp_shop_url('/lookbook/')); ?>">Lookbook</a>
            </nav>
        </div>
        <a class="kp-shophead__logo" href="<?php echo esc_url(kp_shop_url('/')); ?>" aria-label="<?php esc_attr_e('Kuupsy shop', 'kuupsy-atelier'); ?>">
            <img src="<?php echo esc_url($theme_img . 'Kuupsy-logo-white.png'); ?>" alt="<?php bloginfo('name'); ?>">
        </a>
        <div class="kp-shophead__right">
            <a class="kp-shophead__icon" href="<?php echo esc_url(kp_shop_url('/') . '#search'); ?>" data-kp-search-open aria-label="Search">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/></svg>
            </a>
            <a class="kp-shophead__icon" href="<?php echo esc_url(kp_shop_url('/account/')); ?>" aria-label="Account">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c1.2-3.600 4-5.5 7-5.5s5.8 1.9 7 5.5"/></svg>
            </a>
            <a class="kp-shophead__icon" href="<?php echo esc_url(kp_shop_url('/cart/')); ?>" aria-label="Bag">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 13H5z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg>
                <?php if ($kp_bag > 0) : ?><span class="kp-shophead__count"><?php echo esc_html((string) $kp_bag); ?></span><?php endif; ?>
            </a>
        </div>
    </div>
</header>
<?php else : ?>
<!-- Dynamic Island header -->
<header class="site-header" id="masthead">
    <div class="island" data-island>
        <a class="island-logo" href="<?php echo esc_url(kp_main_url('/')); ?>" rel="home" aria-label="<?php echo esc_attr(get_bloginfo('name')); ?>">
            <img class="brand-logo" src="<?php echo esc_url($theme_img . 'Kuupsy-logo-white.png'); ?>" alt="<?php bloginfo('name'); ?>">
        </a>

        <nav class="island-nav" aria-label="<?php esc_attr_e('Primary Navigation', 'kuupsy-atelier'); ?>">
            <?php foreach ($kp_groups as $gi => $g) : ?>
                <?php if ($g[0] !== '') : ?>
                    <div class="island-drop" data-drop>
                        <button type="button" class="island-drop-btn<?php echo $kp_group_current($g) ? ' is-current' : ''; ?>" aria-expanded="false" aria-controls="drop-<?php echo (int) $gi; ?>">
                            <?php echo esc_html($g[0]); ?><svg width="9" height="6" viewBox="0 0 9 6" aria-hidden="true"><path d="M1 1l3.5 3.5L8 1" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>
                        </button>
                        <div class="island-drop-panel" id="drop-<?php echo (int) $gi; ?>">
                            <?php foreach ($g[1] as $m) : ?>
                                <?php echo $kp_link($m, 'island-drop-link'); ?>
                                    <span class="idl-title"><?php echo esc_html($m[1]); ?></span>
                                <?php echo $kp_end($m); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else : foreach ($g[1] as $m) : ?>
                    <a href="<?php echo esc_url(kp_main_url($m[0])); ?>"<?php echo $kp_is($m[0]); ?>><?php echo esc_html($m[1]); ?></a>
                <?php endforeach; endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="island-now" aria-hidden="true"><span class="island-dot"></span><span class="island-label"><?php echo esc_html($kp_label); ?></span></div>

        <?php if (!kp_is_shop()) : ?>
        <a class="island-shop" href="<?php echo esc_url(kp_shop_url('/')); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 13H5z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg>Shop</a>
        <?php endif; ?>
        <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="mobile-menu" aria-label="<?php esc_attr_e('Open menu', 'kuupsy-atelier'); ?>">
            <span class="nav-toggle-label">Menu</span>
            <span class="nav-toggle-icon" aria-hidden="true"><i></i><i></i></span>
        </button>
    </div>
</header>
<?php endif; ?>

<!-- Full-screen menu: grows out of the island -->
<div class="mobile-menu" id="mobile-menu" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Site menu', 'kuupsy-atelier'); ?>" inert>
    <div class="mobile-menu-inner" data-lenis-prevent>
        <div class="mm-grid">
            <nav class="mobile-nav" aria-label="<?php esc_attr_e('Mobile Navigation', 'kuupsy-atelier'); ?>">
                <?php if (!kp_is_shop()) : ?>
                <a class="mm-shop" href="<?php echo esc_url(kp_shop_url('/')); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 13H5z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg>Shop</a>
                <?php else : ?>
                <a class="mm-shop mm-home" href="<?php echo esc_url(kp_main_url('/')); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11.5 12 5l8 6.5V20a1 1 0 0 1-1 1h-4.5v-6h-5v6H5a1 1 0 0 1-1-1z"/></svg>Home</a>
                <?php endif; ?>
                <?php $i = 0; foreach ($kp_groups as $g) : ?>
                    <div class="mm-group">
                        <?php if ($g[0] !== '') : ?><p class="mm-group-label"><?php echo esc_html($g[0]); ?></p><?php endif; ?>
                        <ol>
                            <?php foreach ($g[1] as $m) : ?>
                                <li style="--i:<?php echo (int) $i++; ?>"<?php echo !empty($m[3]) ? ' class="mm-sub"' : ''; ?>>
                                    <?php echo $kp_link($m); ?>
                                        <span class="mm-num"><?php echo sprintf('%02d', $i); ?></span>
                                        <span class="mm-title"><?php echo esc_html($m[1]); ?></span>
                                    <?php echo $kp_end($m); ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endforeach; ?>
            </nav>
            <aside class="mm-side">
                <a class="mm-feature" href="<?php echo esc_url(kp_main_url('/bridal/')); ?>">
                    <img src="<?php echo esc_url($theme_img . 'wedding/IMG_1578-Edit-1.jpg'); ?>" alt="" loading="lazy" decoding="async">
                    <span class="mm-feature-cap"><small>Featured</small>Bridal, in Motion</span>
                </a>
                <div class="mobile-menu-foot">
                    <a href="<?php echo esc_url(kp_main_url('/size-guide/')); ?>">Size Guide</a>
                    <a href="<?php echo esc_url(kp_main_url('/shipping-returns/')); ?>">Shipping &amp; Returns</a>
                    <button type="button" class="mm-concierge btn-concierge-trigger"><span aria-hidden="true">&#10022;</span> Ask our stylist</button>
                </div>
            </aside>
        </div>
    </div>
</div>
<main id="primary" class="site-main">
