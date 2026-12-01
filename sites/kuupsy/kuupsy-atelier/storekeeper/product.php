<?php
/**
 * Kuupsy product page. Same data and the same data-sk-* hooks as the plugin's
 * product.php (so product.js keeps switching photos and prices); only the
 * layout is the atelier's: a rail of sibling pieces, a large photo on a soft
 * circle, big serif title, gold price, round option chips and a feature strip.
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

$related = $view->related((int) $product['id'], $product['category_id'] ?? null);

$selectionUrl = static function (string $optionSlug, string $valueSlug) use ($product): string {
    $query = $product['selection'];
    $query[$optionSlug] = $valueSlug;

    return add_query_arg($query, $product['url']);
};

get_header();

$making = $product['fulfilment'] ?? ['mode' => 'stock', 'lead_time' => null, 'measurements' => 'none', 'size_chart' => null];
$mode = (string) $making['mode'];
$features = match ($mode) {
    'bespoke' => [['feather', 'Made for you', 'Cut from your measurements'], ['shield', 'Fitted by the atelier', 'Consultation first'], ['truck', 'Worldwide delivery', 'Nigeria and abroad']],
    'made_to_order' => [['feather', 'Made to order', 'Cut and sewn for you'], ['shield', 'Secure checkout', 'Card or bank transfer'], ['truck', 'Worldwide delivery', 'Nigeria and abroad']],
    default => [['feather', 'Ready to wear', 'Ships from the atelier'], ['shield', 'Secure checkout', 'Card or bank transfer'], ['truck', 'Worldwide delivery', 'Nigeria and abroad']],
};
$icons = [
    'feather' => '<path d="M20 4c-6 0-12 4-12 11v3M20 4c0 6-4 12-11 12H6M8 15 4 20"/>',
    'shield' => '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.500 7-10V6z"/><path d="m9.500 12 2 2 3.500-4"/>',
    'truck' => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7.500" cy="17.500" r="1.800"/><circle cx="17" cy="17.500" r="1.800"/>',
];
?>

<div class="kp-pdp">
    <div class="kp-pdp__wrap<?php echo $related === [] ? ' kp-pdp__wrap--solo' : ''; ?>">
        <?php if ($related !== []) : ?>
            <aside class="kp-pdp__rail" aria-label="More in <?php echo esc_attr((string) ($product['category']['name'] ?? 'the collection')); ?>">
                <p class="kp-pdp__rail-title"><?php echo esc_html((string) ($product['category']['name'] ?? 'More pieces')); ?></p>
                <ul>
                    <?php foreach ($related as $card) : ?>
                        <li>
                            <a href="<?php echo esc_url($card['url']); ?>">
                                <span class="kp-pdp__rail-img">
                                    <?php if (is_array($card['image'])) : ?><img src="<?php echo esc_url($card['image']['src']); ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
                                </span>
                                <span class="kp-pdp__rail-name"><?php echo esc_html($card['name']); ?></span>
                                <span class="kp-pdp__rail-price"><?php echo esc_html($card['price']['label']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </aside>
        <?php endif; ?>

        <div class="kp-pdp__main" data-sk-product>
            <nav class="kp-pdp__crumbs" aria-label="Breadcrumb">
                <a href="<?php echo esc_url($view->shopUrl()); ?>">Shop</a>
                <?php if ($product['category'] !== null) : ?>
                    <span aria-hidden="true">/</span>
                    <a href="<?php echo esc_url($product['category']['url']); ?>"><?php echo esc_html($product['category']['name']); ?></a>
                <?php endif; ?>
            </nav>

            <div class="kp-pdp__stage">
                <figure class="kp-pdp__photo">
                    <?php $hero = $product['gallery'][0] ?? null; ?>
                    <?php if ($hero !== null) : ?>
                        <img
                            data-sk-hero
                            src="<?php echo esc_url($hero['src']); ?>"
                            <?php if ($hero['srcset'] !== '') : ?>srcset="<?php echo esc_attr($hero['srcset']); ?>"<?php endif; ?>
                            sizes="(max-width: 900px) 100vw, 560px"
                            alt="<?php echo esc_attr($hero['alt'] !== '' ? $hero['alt'] : $product['name']); ?>"
                            width="<?php echo esc_attr((string) max(1, $hero['width'])); ?>"
                            height="<?php echo esc_attr((string) max(1, $hero['height'])); ?>"
                            fetchpriority="high"
                            decoding="async"
                        />
                    <?php else : ?>
                        <span class="kp-pdp__placeholder"><?php echo esc_html(mb_strtoupper(mb_substr($product['name'], 0, 2))); ?></span>
                    <?php endif; ?>
                </figure>

                <?php if (count($product['gallery']) > 1) : ?>
                    <ul class="kp-pdp__thumbs" data-sk-thumbs>
                        <?php foreach ($product['gallery'] as $index => $image) : ?>
                            <li>
                                <button type="button" class="skf-thumb<?php echo $index === 0 ? ' is-active' : ''; ?>" data-sk-thumb
                                    data-src="<?php echo esc_url($image['src']); ?>" data-srcset="<?php echo esc_attr($image['srcset']); ?>"
                                    aria-label="Photo <?php echo esc_attr((string) ($index + 1)); ?>">
                                    <img src="<?php echo esc_url($image['src']); ?>" alt="" loading="lazy" />
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="kp-pdp__info">
                <h1 class="kp-pdp__title"><?php echo esc_html($product['name']); ?></h1>

                <p class="kp-pdp__price">
                    <span data-sk-price><?php echo esc_html($selectedVariant['price_label'] ?? 'Ask for price'); ?></span>
                </p>
                <p class="kp-pdp__stock skf-stock<?php echo $product['in_stock'] || $mode === 'bespoke' ? '' : ' is-out'; ?>" data-sk-stock><?php echo esc_html($selectedVariant['stock_label'] ?? 'Out of stock'); ?></p>

                <?php if ($product['short_description'] !== '') : ?>
                    <p class="kp-pdp__summary"><?php echo esc_html($product['short_description']); ?></p>
                <?php endif; ?>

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
                    <div class="skf-option kp-pdp__option" data-sk-option="<?php echo esc_attr($option['slug']); ?>">
                        <div class="skf-option__head">
                            <span class="skf-option__name"><?php echo esc_html($option['name']); ?></span>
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

                        <div class="kp-pdp__buy">
                            <label class="skf-add__qty" for="skf-add-qty">
                                <span>Qty</span>
                                <input id="skf-add-qty" type="number" name="qty" value="1" min="1" max="<?php echo esc_attr((string) max(1, (int) $selectedVariant['available'])); ?>">
                            </label>
                            <button type="submit" class="skf-button"><?php echo esc_html((string) apply_filters('storekeeper_add_to_cart_label', 'Add to cart', $product)); ?></button>
                        </div>
                    </form>
                <?php elseif ($selectedVariant !== null) : ?>
                    <p class="skf-notice">This option is out of stock. Choose another colour or ask us when it is back.</p>
                <?php endif; ?>

                <?php if ($product['description'] !== '') : ?>
                    <details class="kp-pdp__more" open>
                        <summary>Details</summary>
                        <div class="skf-product__description"><?php echo wp_kses_post(wpautop($product['description'])); ?></div>
                    </details>
                <?php endif; ?>
            </div>

            <ul class="kp-pdp__features">
                <?php foreach ($features as [$icon, $head, $sub]) : ?>
                    <li>
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><?php echo $icons[$icon]; // phpcs:ignore WordPress.Security.EscapeOutput ?></svg>
                        <span><strong><?php echo esc_html($head); ?></strong><small><?php echo esc_html($sub); ?></small></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<script type="application/json" id="skf-product-data">
    <?php
    echo wp_json_encode([
        'variants' => $variantPayload,
        'photos' => $photosBySlug,
        'generalPhotos' => array_map(static fn (array $image): array => [
            'src' => $image['src'],
            'srcset' => $image['srcset'],
            'alt' => $image['alt'],
        ], $product['general_photos']),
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
