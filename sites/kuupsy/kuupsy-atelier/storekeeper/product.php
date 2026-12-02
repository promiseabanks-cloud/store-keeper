<?php
/**
 * Kuupsy product page, cinematic edition. Same data and the same data-sk-* hooks
 * as the plugin's product.php (so product.js keeps switching prices and
 * variants). The layout is the atelier's: a full-bleed hero that slides through
 * the piece's colours (landscape photos), a strip of colour tiles, then every
 * photo of the chosen colour beside a sticky buying panel.
 *
 * @var \StoreKeeper\Commerce\Storefront\CatalogView $view
 */

use StoreKeeper\Commerce\Storefront\Storefront;

defined('ABSPATH') || exit;

$view = Storefront::view();
$product = Storefront::currentProduct();

if ($product === null) {
    return;
}

$selection = $product['selection'];
$selectedVariant = $product['selected_variant_id'] === null
    ? null
    : $product['variants'][$product['selected_variant_id']] ?? null;

$valueSlugById = [];
foreach ($product['options'] as $option) {
    foreach ($option['values'] as $value) {
        $valueSlugById[$value['id']] = $value['slug'];
    }
}

$photosBySlug = [];
foreach ($product['photos_by_value'] as $valueId => $images) {
    $slug = $valueSlugById[$valueId] ?? null;
    if ($slug !== null) {
        $photosBySlug[$slug] = array_map(static fn (array $image): array => [
            'src' => $image['src'],
            'srcset' => $image['srcset'],
            'alt' => $image['alt'],
            'w' => (int) $image['width'],
            'h' => (int) $image['height'],
        ], $images);
    }
}

$variantPayload = [];
foreach ($product['variants'] as $variant) {
    $slugs = [];
    foreach ($variant['value_ids'] as $valueId) {
        if (isset($valueSlugById[$valueId])) {
            $slugs[] = $valueSlugById[$valueId];
        }
    }
    $variantPayload[] = [
        'id' => $variant['id'],
        'values' => array_values(array_unique($slugs)),
        'price' => $variant['price_label'],
        'stock' => $variant['stock_label'],
        'in_stock' => $variant['in_stock'],
    ];
}

$related = $view->related((int) $product['id'], $product['category_id'] ?? null, 8);
if (count($related) < 4) {
    // Fill the carousel from the rest of the shop when the collection is small.
    $seen = [(string) $product['url']];
    foreach ($related as $card) {
        $seen[] = (string) $card['url'];
    }
    foreach ($view->grid('', null, 1, 12)['items'] as $card) {
        if (!in_array((string) $card['url'], $seen, true) && count($related) < 8) {
            $related[] = $card;
            $seen[] = (string) $card['url'];
        }
    }
}

$selectionUrl = static function (string $optionSlug, string $valueSlug) use ($product): string {
    $query = $product['selection'];
    $query[$optionSlug] = $valueSlug;

    return add_query_arg($query, $product['url']);
};

// The colour option drives photos. Each colour with photos becomes a hero slide.
$colourOption = null;
foreach ($product['options'] as $option) {
    if ($option['is_media']) {
        $colourOption = $option;
        break;
    }
}

$isLandscape = static fn (array $image): bool => (int) $image['width'] > (int) $image['height'];
$leadOf = static function (array $images) use ($isLandscape): ?array {
    foreach ($images as $image) {
        if ($isLandscape($image)) {
            return $image;
        }
    }

    return $images[0] ?? null;
};

$slides = [];
if ($colourOption !== null) {
    foreach ($colourOption['values'] as $value) {
        $images = $product['photos_by_value'][$value['id']] ?? [];
        $lead = $leadOf($images);
        if ($lead !== null) {
            $slides[] = ['slug' => $value['slug'], 'name' => $value['value'], 'hex' => $value['color_hex'], 'image' => $lead, 'count' => count($images), 'thumb' => $images[0]];
        }
    }
}
if ($slides === []) {
    // No colours: slide through the product's landscape photos, or its first few.
    $pool = $product['gallery'];
    $landscape = array_values(array_filter($pool, $isLandscape));
    foreach (array_slice($landscape !== [] ? $landscape : $pool, 0, $landscape !== [] ? 5 : 3) as $image) {
        $slides[] = ['slug' => '', 'name' => '', 'hex' => null, 'image' => $image, 'count' => 0, 'thumb' => $image];
    }
}

$colourSlug = $colourOption !== null ? (string) ($selection[$colourOption['slug']] ?? '') : '';
$activeSlide = 0;
foreach ($slides as $index => $slide) {
    if ($slide['slug'] !== '' && $slide['slug'] === $colourSlug) {
        $activeSlide = $index;
    }
}
$colourName = $slides[$activeSlide]['name'] ?? '';
$hasColours = $colourOption !== null && count(array_filter($slides, static fn (array $slide): bool => $slide['slug'] !== '')) > 0;

get_header();

$making = $product['fulfilment'] ?? ['mode' => 'stock', 'lead_time' => null, 'measurements' => 'none', 'size_chart' => null];
$mode = (string) $making['mode'];
$cardFile = dirname((new ReflectionClass(Storefront::class))->getFileName(), 3) . '/templates/storefront/parts/card.php';
$badge = match ($mode) {
    'bespoke' => 'Bespoke',
    'made_to_order' => 'Made to order',
    default => '',
};
$features = [
    ['feather', $mode === 'stock' ? 'Ready to wear' : ($mode === 'bespoke' ? 'Made for you' : 'Made to order'), $mode === 'stock' ? 'Ships from the atelier' : 'Cut and sewn for you'],
    ['shield', 'Secure payment', 'Card or bank transfer'],
    ['truck', 'Worldwide delivery', 'Nigeria and abroad'],
];
$icons = [
    'feather' => '<path d="M20 4c-6 0-12 4-12 11v3M20 4c0 6-4 12-11 12H6M8 15 4 20"/>',
    'shield' => '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/><path d="m9.5 12 2 2 3.5-4"/>',
    'truck' => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
];
$stockOk = $product['in_stock'] || $mode === 'bespoke';
?>

<div class="kp-pdp" data-sk-product data-kp-colour-option="<?php echo esc_attr($colourOption !== null && $hasColours ? $colourOption['slug'] : ''); ?>">

    <section class="kp-pdp-hero" data-kp-hero aria-roledescription="carousel" aria-label="<?php echo esc_attr($product['name']); ?>">
        <div class="kp-pdp-hero__stage">
            <?php foreach ($slides as $index => $slide) : ?>
                <?php
                $image = $slide['image'];
                $portrait = !$isLandscape($image);
                $alt = $image['alt'] !== '' ? $image['alt'] : trim($product['name'] . ' ' . $slide['name']);
                ?>
                <figure class="kp-pdp-hero__slide<?php echo $index === $activeSlide ? ' is-active' : ''; ?><?php echo $portrait ? ' is-portrait' : ''; ?>"
                    data-kp-slide data-colour="<?php echo esc_attr($slide['slug']); ?>" data-name="<?php echo esc_attr($slide['name']); ?>"
                    <?php echo $index === $activeSlide ? '' : 'aria-hidden="true"'; ?>>
                    <?php if ($portrait) : ?>
                        <img class="kp-pdp-hero__bg" src="<?php echo esc_url($image['src']); ?>" alt="" aria-hidden="true" loading="<?php echo $index === $activeSlide ? 'eager' : 'lazy'; ?>" decoding="async" />
                    <?php endif; ?>
                    <img
                        class="kp-pdp-hero__img"
                        src="<?php echo esc_url($image['src']); ?>"
                        <?php if ($image['srcset'] !== '') : ?>srcset="<?php echo esc_attr($image['srcset']); ?>" sizes="100vw"<?php endif; ?>
                        alt="<?php echo esc_attr($alt); ?>"
                        width="<?php echo esc_attr((string) max(1, $image['width'])); ?>"
                        height="<?php echo esc_attr((string) max(1, $image['height'])); ?>"
                        <?php echo $index === $activeSlide ? 'fetchpriority="high"' : 'loading="lazy"'; ?>
                        decoding="async"
                    />
                </figure>
            <?php endforeach; ?>
            <?php if ($slides === []) : ?>
                <div class="kp-pdp-hero__slide is-active is-empty"><span aria-hidden="true"><?php echo esc_html(mb_strtoupper(mb_substr($product['name'], 0, 2))); ?></span></div>
            <?php endif; ?>

            <div class="kp-pdp-hero__shade" aria-hidden="true"></div>

            <div class="kp-pdp-hero__copy">
                <nav class="kp-pdp-hero__crumbs" aria-label="Breadcrumb">
                    <a href="<?php echo esc_url($view->shopUrl()); ?>">Shop</a>
                    <?php if ($product['category'] !== null) : ?>
                        <span aria-hidden="true">/</span>
                        <a href="<?php echo esc_url($product['category']['url']); ?>"><?php echo esc_html($product['category']['name']); ?></a>
                    <?php endif; ?>
                    <?php if ($badge !== '') : ?><span class="kp-pdp-hero__badge"><?php echo esc_html($badge); ?></span><?php endif; ?>
                </nav>
                <h1 class="kp-pdp-hero__title"><span><?php echo esc_html($product['name']); ?></span></h1>
                <p class="kp-pdp-hero__colour" data-kp-hero-colour<?php echo $colourName === '' ? ' hidden' : ''; ?>>
                    <span data-kp-colour-name><?php echo esc_html($colourName); ?></span>
                    <?php if (count($slides) > 1) : ?><span class="kp-pdp-hero__count"><span data-kp-index>1</span> / <?php echo esc_html((string) count($slides)); ?></span><?php endif; ?>
                </p>
            </div>

            <?php if (count($slides) > 1) : ?>
                <div class="kp-pdp-hero__controls">
                    <div class="kp-pdp-hero__dots" role="tablist" aria-label="Colours">
                        <?php foreach ($slides as $index => $slide) : ?>
                            <button type="button" role="tab" class="kp-pdp-hero__dot<?php echo $index === $activeSlide ? ' is-active' : ''; ?>" data-kp-dot="<?php echo esc_attr((string) $index); ?>"
                                aria-selected="<?php echo $index === $activeSlide ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr($slide['name'] !== '' ? $slide['name'] : 'Photo ' . ($index + 1)); ?>"><i></i></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="kp-pdp-hero__arrows">
                        <button type="button" data-kp-prev-slide aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
                        <button type="button" data-kp-next-slide aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
                    </div>
                </div>
            <?php endif; ?>

            <a class="kp-pdp-hero__cue" href="#kp-stage" aria-label="Scroll to the photos"><span></span></a>
        </div>
    </section>

    <?php if ($hasColours && count($slides) > 1) : ?>
        <nav class="kp-pdp-colours" aria-label="Choose a colour" data-kp-reveal>
            <p class="kp-pdp-colours__label">Colour <span data-kp-colour-name><?php echo esc_html($colourName); ?></span></p>
            <ul class="kp-pdp-colours__list">
                <?php foreach ($slides as $index => $slide) : ?>
                    <li>
                        <button type="button" class="kp-pdp-colours__tile<?php echo $index === $activeSlide ? ' is-active' : ''; ?>" data-kp-colour="<?php echo esc_attr($slide['slug']); ?>" aria-pressed="<?php echo $index === $activeSlide ? 'true' : 'false'; ?>">
                            <span class="kp-pdp-colours__thumb">
                                <img src="<?php echo esc_url($slide['thumb']['src']); ?>" alt="" loading="lazy" decoding="async" />
                            </span>
                            <span class="kp-pdp-colours__name"><?php if ($slide['hex'] !== null) : ?><i style="background: <?php echo esc_attr($slide['hex']); ?>"></i><?php endif; ?><?php echo esc_html($slide['name']); ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <div class="kp-pdp__wrap">
        <div class="kp-pdp__stage" id="kp-stage">
            <section class="kp-gal" data-kp-gallery aria-label="Photos"<?php echo $product['gallery'] === [] ? ' hidden' : ''; ?>>
                <header class="kp-gal__head">
                    <h2><?php if ($colourName !== '') : ?>The <span data-kp-colour-name><?php echo esc_html($colourName); ?></span> edit<?php else : ?>Photos<?php endif; ?></h2>
                    <span class="kp-gal__count" data-kp-count><?php echo esc_html((string) count($product['gallery'])); ?> photos</span>
                </header>
                <div class="kp-gal__grid" data-kp-grid>
                    <?php foreach ($product['gallery'] as $index => $image) : ?>
                        <figure class="kp-gal__item<?php echo $isLandscape($image) ? ' is-landscape' : ''; ?>" style="--i: <?php echo esc_attr((string) min($index, 8)); ?>">
                            <button type="button" class="kp-gal__open" data-kp-open="<?php echo esc_attr((string) $index); ?>" aria-label="View photo <?php echo esc_attr((string) ($index + 1)); ?> larger">
                                <img
                                    src="<?php echo esc_url($image['src']); ?>"
                                    <?php if ($image['srcset'] !== '') : ?>srcset="<?php echo esc_attr($image['srcset']); ?>" sizes="(min-width: 1024px) 46vw, 100vw"<?php endif; ?>
                                    alt="<?php echo esc_attr($image['alt'] !== '' ? $image['alt'] : $product['name']); ?>"
                                    width="<?php echo esc_attr((string) max(1, $image['width'])); ?>"
                                    height="<?php echo esc_attr((string) max(1, $image['height'])); ?>"
                                    loading="<?php echo $index < 2 ? 'eager' : 'lazy'; ?>"
                                    decoding="async"
                                />
                            </button>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </section>

            <aside class="kp-pdp__info" id="kp-buy" data-kp-reveal>
                <p class="kp-pdp__title"><?php echo esc_html($product['name']); ?></p>

                <?php if ($product['short_description'] !== '') : ?>
                    <p class="kp-pdp__summary"><?php echo esc_html($product['short_description']); ?></p>
                <?php endif; ?>

                <p class="kp-pdp__price" data-sk-price><?php echo esc_html($selectedVariant['price_label'] ?? 'Ask for price'); ?></p>

                <?php foreach ($product['options'] as $option) : ?>
                    <?php
                    $selectedValue = $selection[$option['slug']] ?? '';
                    $label = '';
                    foreach ($option['values'] as $value) {
                        if ($value['slug'] === $selectedValue) {
                            $label = $value['value'];
                        }
                    }
                    ?>
                    <div class="skf-option kp-pdp__option<?php echo $colourOption !== null && $option['slug'] === $colourOption['slug'] ? ' is-colour-group' : ''; ?>" data-sk-option="<?php echo esc_attr($option['slug']); ?>">
                        <div class="skf-option__head">
                            <span class="skf-option__name"><?php echo esc_html($option['name']); ?>:</span>
                            <span class="skf-option__value" data-sk-option-label><?php echo esc_html($label); ?></span>
                        </div>
                        <div class="skf-option__values<?php echo $option['display'] === 'color' ? ' is-color' : ''; ?>">
                            <?php foreach ($option['values'] as $value) : ?>
                                <?php $isSelected = $value['slug'] === $selectedValue; ?>
                                <a
                                    class="skf-swatch<?php echo $isSelected ? ' is-selected' : ''; ?><?php echo $value['color_hex'] === null ? ' is-label' : ''; ?>"
                                    href="<?php echo esc_url($selectionUrl($option['slug'], $value['slug'])); ?>"
                                    data-sk-swatch
                                    data-option="<?php echo esc_attr($option['slug']); ?>"
                                    data-value="<?php echo esc_attr($value['slug']); ?>"
                                    data-value-id="<?php echo esc_attr((string) $value['id']); ?>"
                                    aria-pressed="<?php echo $isSelected ? 'true' : 'false'; ?>"
                                    <?php if ($value['color_hex'] !== null) : ?>style="--skf-swatch: <?php echo esc_attr($value['color_hex']); ?>"<?php endif; ?>
                                >
                                    <?php if ($value['color_hex'] !== null) : ?><span class="skf-swatch__chip" aria-hidden="true"></span><?php endif; ?>
                                    <span class="skf-swatch__name"><?php echo esc_html($value['value']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <p class="kp-pdp__facts">
                    <a class="kp-pdp__fact" href="<?php echo esc_url(kp_main_url('/size-guide/')); ?>" data-kp-size-open>
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="8" rx="1"/><path d="M7 8v3M11 8v4M15 8v3M19 8v4"/></svg>
                        Size guide
                    </a>
                    <span class="kp-pdp__fact skf-stock<?php echo $stockOk ? '' : ' is-out'; ?>" data-sk-stock><?php echo esc_html($selectedVariant['stock_label'] ?? 'Out of stock'); ?></span>
                </p>

                <?php if ($mode === 'bespoke') : ?>
                    <div class="skf-bespoke">
                        <p class="skf-bespoke__lede">Made only for you, from your measurements. It starts with a consultation.</p>
                        <?php
                        echo wp_kses_post(apply_filters(
                            'storekeeper_bespoke_cta',
                            '<a class="skf-button" href="' . esc_url(home_url('/contact/')) . '">Book a consultation</a>',
                            $product
                        ));
                        ?>
                    </div>
                <?php elseif ($selectedVariant !== null && $selectedVariant['in_stock']) : ?>
                    <form class="skf-add<?php echo $mode === 'made_to_order' ? ' is-made-to-order' : ''; ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="storekeeper_cart">
                        <input type="hidden" name="cart_action" value="add">
                        <input type="hidden" name="variant_id" value="<?php echo esc_attr((string) $selectedVariant['id']); ?>">
                        <?php wp_nonce_field('storekeeper_cart'); ?>

                        <?php if ($mode === 'made_to_order' && $making['measurements'] !== 'none') : ?>
                            <?php $required = $making['measurements'] === 'required'; ?>
                            <details class="skf-measure"<?php echo $required ? ' open' : ''; ?>>
                                <summary>
                                    <span class="skf-measure__title">Your measurements</span>
                                    <span class="skf-measure__hint"><?php echo $required ? 'Needed to make this piece' : 'Optional: we can also take them at a fitting'; ?></span>
                                </summary>
                                <div class="skf-measure__unit" role="radiogroup" aria-label="Unit">
                                    <label><input type="radio" name="measurements[unit]" value="cm" checked> cm</label>
                                    <label><input type="radio" name="measurements[unit]" value="in"> inches</label>
                                </div>
                                <div class="skf-measure__grid">
                                    <?php foreach (\StoreKeeper\Commerce\Fulfilment\Fulfilment::MEASUREMENT_FIELDS as $key => $fieldLabel) : ?>
                                        <label class="skf-measure__field">
                                            <span><?php echo esc_html($fieldLabel); ?></span>
                                            <input type="number" inputmode="decimal" step="0.1" min="1" name="measurements[values][<?php echo esc_attr($key); ?>]">
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <label class="skf-measure__note">
                                    <span>Notes for the tailor</span>
                                    <textarea name="measurements[note]" rows="2" maxlength="500" placeholder="Fit, length, anything we should know"></textarea>
                                </label>
                            </details>
                        <?php endif; ?>

                        <div class="skf-add__qty kp-pdp__qty" data-kp-qty>
                            <button type="button" data-kp-qty-minus aria-label="Fewer">−</button>
                            <input id="skf-add-qty" type="number" name="qty" value="1" min="1" max="<?php echo esc_attr((string) max(1, (int) $selectedVariant['available'])); ?>" aria-label="Quantity">
                            <button type="button" data-kp-qty-plus aria-label="More">+</button>
                        </div>
                        <button type="submit" class="skf-button"><?php echo esc_html((string) apply_filters('storekeeper_add_to_cart_label', 'Add to cart', $product)); ?></button>
                    </form>
                <?php elseif ($selectedVariant !== null) : ?>
                    <p class="skf-notice">This option is out of stock. Choose another colour or ask us when it is back.</p>
                <?php endif; ?>

                <ul class="kp-pdp__features">
                    <?php foreach ($features as [$icon, $head, $sub]) : ?>
                        <li>
                            <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><?php echo $icons[$icon]; // phpcs:ignore WordPress.Security.EscapeOutput ?></svg>
                            <span><strong><?php echo esc_html($head); ?></strong><small><?php echo esc_html($sub); ?></small></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($selectedVariant !== null) : ?>
                    <dl class="kp-pdp__meta">
                        <div><dt>SKU</dt><dd><?php echo esc_html($selectedVariant['sku']); ?></dd></div>
                        <?php if ($product['category'] !== null) : ?>
                            <div><dt>Collection</dt><dd><a href="<?php echo esc_url($product['category']['url']); ?>"><?php echo esc_html($product['category']['name']); ?></a></dd></div>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
            </aside>
        </div>
        <section class="kp-pdp__tabs" data-kp-tabs>
            <div class="kp-pdp__tablist" role="tablist">
                <button type="button" role="tab" class="is-active" aria-selected="true" data-kp-tab="desc">Description</button>
                <button type="button" role="tab" aria-selected="false" data-kp-tab="fit">Size &amp; fit</button>
                <button type="button" role="tab" aria-selected="false" data-kp-tab="ship">Delivery &amp; returns</button>
            </div>
            <div class="kp-pdp__panels">
                <div role="tabpanel" data-kp-panel="desc">
                    <?php if ($product['description'] !== '') : ?>
                        <div class="skf-product__description"><?php echo wp_kses_post(wpautop($product['description'])); ?></div>
                    <?php else : ?>
                        <p>Details for this piece are coming soon.</p>
                    <?php endif; ?>
                </div>
                <div role="tabpanel" data-kp-panel="fit" hidden>
                    <p>
                        <?php echo $mode === 'stock'
                            ? 'Choose your size above. If you are between sizes or want a custom fit, the atelier can help.'
                            : 'This piece is made for you. Enter your measurements above, or we can take them at a fitting.'; ?>
                    </p>
                    <?php kp_size_chart_render(); ?>
                </div>
                <div role="tabpanel" data-kp-panel="ship" hidden>
                    <p>We deliver across Nigeria and abroad. Delivery cost and time are shown at checkout for your address.</p>
                    <p><a href="<?php echo esc_url(kp_main_url('/shipping-returns/')); ?>">Read shipping and returns</a></p>
                </div>
            </div>
        </section>

        <?php if ($related !== []) : ?>
            <section class="kp-pdp__also" data-kp-carousel>
                <div class="kp-pdp__also-head">
                    <h2>You might also like</h2>
                    <div class="kp-pdp__arrows">
                        <button type="button" data-kp-prev aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
                        <button type="button" data-kp-next aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
                    </div>
                </div>
                <div class="kp-pdp__track" data-kp-track>
                    <?php foreach ($related as $card) : ?>
                        <?php require $cardFile; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>

<dialog class="kp-size-dialog" data-kp-size-dialog aria-label="Size guide">
    <div class="kp-size-dialog__head">
        <h2>Size guide</h2>
        <button type="button" data-kp-size-close aria-label="Close">×</button>
    </div>
    <?php kp_size_chart_render(); ?>
</dialog>

<script type="application/json" id="skf-product-data">
    <?php
    echo wp_json_encode([
        'variants' => $variantPayload,
        'photos' => $photosBySlug,
        'generalPhotos' => array_map(static fn (array $image): array => [
            'src' => $image['src'],
            'srcset' => $image['srcset'],
            'alt' => $image['alt'],
            'w' => (int) $image['width'],
            'h' => (int) $image['height'],
        ], $product['general_photos']),
        'colourOption' => $hasColours ? $colourOption['slug'] : '',
        'colourNames' => array_column(array_filter($slides, static fn (array $slide): bool => $slide['slug'] !== ''), 'name', 'slug'),
        'productName' => $product['name'],
        'selection' => $selection,
        'labels' => [
            'inStock' => 'In stock',
            'outOfStock' => 'Out of stock',
            'ask' => 'Ask for price',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    ?>
</script>

<?php
get_footer();
