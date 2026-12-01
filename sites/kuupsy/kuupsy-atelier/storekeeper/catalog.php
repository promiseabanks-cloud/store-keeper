<?php
/**
 * Kuupsy shop home and collection pages: a full-bleed hero slider, collection
 * tabs, then the product grid. Overrides the plugin's catalog.php.
 *
 * The shop home slides through the collections; a collection page slides
 * through that collection's pieces under its own name.
 */

use StoreKeeper\Commerce\Storefront\Storefront;

defined('ABSPATH') || exit;

$view = Storefront::view();
$viewName = (string) get_query_var(Storefront::VIEW);
$category = $viewName === 'category' ? Storefront::currentCategory() : null;
$search = isset($_GET['q']) ? sanitize_text_field(wp_unslash((string) $_GET['q'])) : '';
$page = Storefront::currentPage();
$perPage = 12;

$grid = $view->grid($search, $category === null ? null : (int) $category['id'], $page, $perPage);

$baseUrl = $category === null
    ? $view->shopUrl($search)
    : add_query_arg('q', $search === '' ? false : $search, $view->categoryUrl((string) $category['slug']));
$pageUrl = static fn (int $number): string => $number <= 1 ? $baseUrl : add_query_arg('pg', $number, $baseUrl);

$collections = $view->categories();

// Hero slides ----------------------------------------------------------------
$slides = [];
if ($search === '' && $page === 1) {
    if ($category === null) {
        foreach ($collections as $c) {
            if ($c['count'] < 1) {
                continue;
            }
            $first = $view->grid('', $c['id'], 1, 1)['items'][0] ?? null;
            $slides[] = [
                'word' => $c['name'],
                'kicker' => 'The collection',
                'title' => $c['name'],
                'meta' => sprintf('%d piece%s', $c['count'], $c['count'] === 1 ? '' : 's'),
                'url' => $c['url'],
                'cta' => 'Explore ' . $c['name'],
                'image' => $first['image'] ?? null,
            ];
        }
    } else {
        foreach ($view->grid('', (int) $category['id'], 1, 5)['items'] as $card) {
            $slides[] = [
                'word' => (string) $category['name'],
                'kicker' => (string) $category['name'],
                'title' => $card['name'],
                'meta' => ($card['price']['is_range'] ? 'From ' : '') . $card['price']['label'],
                'url' => $card['url'],
                'cta' => 'View piece',
                'image' => $card['image'],
            ];
        }
    }
}

$trust = [
    ['Made your way', 'Ready-to-wear, made to order and bespoke'],
    ['Secure checkout', 'Pay by card or bank transfer'],
    ['Worldwide', 'Delivery in Nigeria and abroad'],
    ['Fittings', 'Book a consultation with the atelier'],
];

get_header();
?>

<?php if ($slides !== []) : ?>
    <section class="kp-hero" data-kp-hero aria-roledescription="carousel" aria-label="<?php echo esc_attr($category === null ? 'Collections' : (string) $category['name']); ?>">
        <div class="kp-hero__stage">
            <?php foreach ($slides as $i => $slide) : ?>
                <?php $len = max(4, strlen($slide['word'])); ?>
                <article class="kp-hero__slide<?php echo $i === 0 ? ' is-active' : ''; ?>" data-kp-slide role="group" aria-roledescription="slide" aria-label="<?php echo esc_attr(($i + 1) . ' of ' . count($slides)); ?>"<?php echo $i === 0 ? '' : ' aria-hidden="true"'; ?>>
                    <p class="kp-hero__word" aria-hidden="true" style="--len:<?php echo (int) $len; ?>"><span><?php echo esc_html(strtoupper($slide['word'])); ?></span></p>

                    <a class="kp-hero__figure" href="<?php echo esc_url($slide['url']); ?>" tabindex="-1" aria-hidden="true">
                        <?php if (is_array($slide['image'])) : ?>
                            <img
                                src="<?php echo esc_url($slide['image']['src']); ?>"
                                <?php if (($slide['image']['srcset'] ?? '') !== '') : ?>srcset="<?php echo esc_attr($slide['image']['srcset']); ?>"<?php endif; ?>
                                sizes="(max-width: 700px) 78vw, 480px"
                                alt=""
                                decoding="async"
                                <?php echo $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?>
                            />
                        <?php endif; ?>
                    </a>

                    <div class="kp-hero__copy">
                        <p class="kp-hero__kicker"><?php echo esc_html($slide['kicker']); ?></p>
                        <h2 class="kp-hero__title"><?php echo esc_html($slide['title']); ?></h2>
                        <p class="kp-hero__meta"><?php echo esc_html($slide['meta']); ?></p>
                        <a class="kp-hero__cta" href="<?php echo esc_url($slide['url']); ?>"><?php echo esc_html($slide['cta']); ?><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if (count($slides) > 1) : ?>
                <div class="kp-hero__ui">
                    <button type="button" class="kp-hero__step" data-kp-prev aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
                    <p class="kp-hero__count" aria-live="polite"><b data-kp-now>01</b><span> / <?php echo esc_html(sprintf('%02d', count($slides))); ?></span></p>
                    <button type="button" class="kp-hero__step" data-kp-next aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
                </div>
                <div class="kp-hero__bar" aria-hidden="true"><i data-kp-progress></i></div>
            <?php endif; ?>
        </div>

        <ul class="kp-hero__strip">
            <?php foreach ($trust as [$head, $sub]) : ?>
                <li><strong><?php echo esc_html($head); ?></strong><span><?php echo esc_html($sub); ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<div class="skf-wrap skf-catalog">
    <?php if ($slides === []) : ?>
        <header class="skf-page-head">
            <p class="skf-eyebrow"><?php echo $category === null ? 'Shop' : 'Collection'; ?></p>
            <h1 class="skf-page-title"><?php echo esc_html($category === null ? 'Everything in store' : (string) $category['name']); ?></h1>
            <p class="skf-lede">
                <?php if ($search !== '') : ?>
                    <?php echo esc_html(sprintf('%d result%s for “%s”', $grid['total'], $grid['total'] === 1 ? '' : 's', $search)); ?>
                    · <a href="<?php echo esc_url($baseUrl); ?>">Clear search</a>
                <?php else : ?>
                    <?php echo esc_html(sprintf('%d piece%s', $grid['total'], $grid['total'] === 1 ? '' : 's')); ?>
                <?php endif; ?>
            </p>
        </header>
    <?php endif; ?>

    <?php if (count($collections) > 0) : ?>
        <nav class="kp-tabs" aria-label="Collections">
            <a class="kp-tab-pill<?php echo $category === null ? ' is-current' : ''; ?>" href="<?php echo esc_url($view->shopUrl()); ?>"<?php echo $category === null ? ' aria-current="page"' : ''; ?>>All</a>
            <?php foreach ($collections as $c) : ?>
                <?php $current = $category !== null && (int) $category['id'] === $c['id']; ?>
                <a class="kp-tab-pill<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url($c['url']); ?>"<?php echo $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html($c['name']); ?><sup><?php echo (int) $c['count']; ?></sup></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($slides !== []) : ?>
        <div class="kp-section-head">
            <h2 class="kp-section-title"><?php echo esc_html($category === null ? 'New arrivals' : 'All ' . (string) $category['name']); ?></h2>
            <p class="kp-section-count"><?php echo esc_html(sprintf('%d piece%s', $grid['total'], $grid['total'] === 1 ? '' : 's')); ?></p>
        </div>
    <?php endif; ?>

    <?php
    $heading = '';
    require dirname((new ReflectionClass(Storefront::class))->getFileName(), 3) . '/templates/storefront/parts/grid.php';
    ?>

    <?php if ($grid['pages'] > 1) : ?>
        <nav class="skf-pager" aria-label="Pages">
            <?php if ($grid['page'] > 1) : ?>
                <a class="skf-pager__step" href="<?php echo esc_url($pageUrl($grid['page'] - 1)); ?>" rel="prev">Previous</a>
            <?php endif; ?>
            <span class="skf-pager__count">Page <?php echo esc_html((string) $grid['page']); ?> of <?php echo esc_html((string) $grid['pages']); ?></span>
            <?php if ($grid['page'] < $grid['pages']) : ?>
                <a class="skf-pager__step" href="<?php echo esc_url($pageUrl($grid['page'] + 1)); ?>" rel="next">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

<?php
get_footer();
