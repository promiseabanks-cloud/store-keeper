<?php
/**
 * Kuupsy Lookbook page (shop). Loaded by inc/lookbook.php on /lookbook/.
 * One full-screen editorial photo per look, then a slider of its pieces.
 */

defined('ABSPATH') || exit;

$looks = kp_lookbook_looks();

get_header();
?>

<div class="kp-look-page">
    <h1 class="screen-reader-text">Lookbook</h1>

    <?php if ($looks === []) : ?>
        <section class="kp-look-empty">
            <p class="kp-look__kicker">The Lookbook</p>
            <h2>Looks are on their way</h2>
            <p>New looks land here soon. In the meantime, <a href="<?php echo esc_url(kp_shop_url('/')); ?>">browse every piece</a>.</p>
        </section>
    <?php endif; ?>

    <?php foreach ($looks as $index => $look) : ?>
        <?php
        $image = $look['image'];
        $pieces = $look['pieces'];
        $kicker = $look['kicker'] !== '' ? $look['kicker'] : 'Look ' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
        $title = $look['title'] !== '' ? $look['title'] : 'Look ' . ($index + 1);
        $portrait = $image !== null && $image['w'] > 0 && $image['h'] > $image['w'];
        ?>
        <section class="kp-look" data-kp-look aria-label="<?php echo esc_attr($title); ?>">
            <div class="kp-look__stage<?php echo $portrait ? ' is-portrait' : ''; ?>">
                <?php if ($image !== null) : ?>
                    <?php if ($portrait) : ?>
                        <img class="kp-look__bg" src="<?php echo esc_url($image['src']); ?>" alt="" aria-hidden="true" loading="lazy" decoding="async" />
                    <?php endif; ?>
                    <img
                        class="kp-look__img"
                        src="<?php echo esc_url($image['src']); ?>"
                        <?php if ($image['srcset'] !== '') : ?>srcset="<?php echo esc_attr($image['srcset']); ?>" sizes="100vw"<?php endif; ?>
                        alt="<?php echo esc_attr($image['alt'] !== '' ? $image['alt'] : $title); ?>"
                        <?php if ($image['w'] > 0 && $image['h'] > 0) : ?>width="<?php echo esc_attr((string) $image['w']); ?>" height="<?php echo esc_attr((string) $image['h']); ?>"<?php endif; ?>
                        loading="<?php echo $index === 0 ? 'eager' : 'lazy'; ?>"
                        decoding="async"
                    />
                <?php else : ?>
                    <span class="kp-look__blank" aria-hidden="true"></span>
                <?php endif; ?>
                <div class="kp-look__shade" aria-hidden="true"></div>
                <div class="kp-look__copy" data-kp-reveal>
                    <p class="kp-look__kicker"><?php echo esc_html($kicker); ?><span class="kp-look__num"><?php echo esc_html(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) . ' / ' . str_pad((string) count($looks), 2, '0', STR_PAD_LEFT)); ?></span></p>
                    <h2 class="kp-look__title"><?php echo esc_html($title); ?></h2>
                    <?php if ($pieces !== []) : ?>
                        <a class="kp-look__cue" href="#look-<?php echo esc_attr((string) $index); ?>">Shop the look · <?php echo esc_html((string) count($pieces)); ?> piece<?php echo count($pieces) === 1 ? '' : 's'; ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($pieces !== []) : ?>
                <div class="kp-look__rail" id="look-<?php echo esc_attr((string) $index); ?>" data-kp-rail data-kp-reveal>
                    <div class="kp-look__rail-head">
                        <h3>In this look</h3>
                        <div class="kp-look__arrows">
                            <button type="button" data-kp-rail-prev aria-label="Previous piece"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
                            <button type="button" data-kp-rail-next aria-label="Next piece"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
                        </div>
                    </div>
                    <ul class="kp-look__track" data-kp-rail-track>
                        <?php foreach ($pieces as $card) : ?>
                            <li class="kp-look__piece">
                                <a href="<?php echo esc_url($card['url']); ?>">
                                    <span class="kp-look__piece-media">
                                        <?php if (is_array($card['image'])) : ?>
                                            <img src="<?php echo esc_url($card['image']['src']); ?>" alt="" loading="lazy" decoding="async" />
                                        <?php else : ?>
                                            <span class="kp-look__piece-blank"><?php echo esc_html((string) ($card['initials'] ?? '')); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="kp-look__piece-name"><?php echo esc_html($card['name']); ?></span>
                                    <span class="kp-look__piece-price"><?php echo ($card['price']['is_range'] ?? false) ? 'From ' : ''; ?><?php echo esc_html((string) $card['price']['label']); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

<?php
get_footer();
