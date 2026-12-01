<?php
/**
 * Size chart: one table for kuupsy.com and shop.kuupsy.com.
 *
 * The numbers live in a network option, so one edit shows on both sites.
 * Edit them under Appearance > Size chart (either site's dashboard). Inches
 * are stored; visitors can switch the table to centimetres.
 */

defined('ABSPATH') || exit;

const KP_SIZE_CHART_OPTION = 'kuupsy_size_chart';

/** The chart as first typed up from the atelier's notebook (inches). */
function kp_size_chart_defaults(): array
{
    return [
        'sizes' => ['6', '8', '10', '12', '14', '16', '18', '20'],
        'note' => 'Body measurements in inches. Measure over light clothing, keep the tape level and never pull it tight.',
        'rows' => [
            ['label' => 'Bust', 'public' => true, 'values' => ['34', '36', '38', '40.5', '43', '45', '46', '48']],
            ['label' => 'Waist', 'public' => true, 'values' => ['26', '28', '30', '32', '34', '36', '38', '41']],
            ['label' => 'Hips', 'public' => true, 'values' => ['36', '38', '39', '41', '43', '45', '47', '50']],
            ['label' => 'FFL', 'public' => false, 'values' => ['15', '16', '17', '17.5', '18', '18.5', '19', '19.5']],
            ['label' => 'NATN', 'public' => false, 'values' => ['14', '14', '14.5', '15', '15', '15', '15.5', '16']],
            ['label' => 'BS', 'public' => false, 'values' => ['14', '14.5', '14.5', '15', '15.5', '16', '16.5', '16.75']],
            ['label' => 'XB', 'public' => false, 'values' => ['13.5', '14', '14', '14', '15', '15', '15.5', '15.75']],
            ['label' => 'FS', 'public' => false, 'values' => ['13.5', '13.5', '14', '14.75', '15', '15', '15.5', '16.5']],
            ['label' => 'XC', 'public' => false, 'values' => ['13', '13', '13.5', '14', '14', '14', '14.5', '16']],
            ['label' => 'Row A (second page, name unclear)', 'public' => false, 'values' => ['6', '6.5', '7', '7.5', '8', '8.5', '9', '9.5']],
            ['label' => 'Row B (second page, name unclear)', 'public' => false, 'values' => ['3', '3', '3.5', '4.25', '4.75', '5', '5.25', '5.75']],
        ],
    ];
}

function kp_size_chart(): array
{
    $saved = get_site_option(KP_SIZE_CHART_OPTION);

    return is_array($saved) && !empty($saved['sizes']) ? $saved : kp_size_chart_defaults();
}

/** Prints the table with an in/cm switch. $all shows the hidden rows too (admin preview). */
function kp_size_chart_render(bool $all = false): void
{
    static $assets = false;

    $chart = kp_size_chart();
    $rows = array_values(array_filter($chart['rows'], static fn (array $row): bool => $all || !empty($row['public'])));

    if ($rows === []) {
        return;
    }

    if (!$assets) {
        $assets = true;
        ?>
        <style>
            .kp-sizechart{--sc-ink:#121212;--sc-line:rgba(18,18,18,.1);color:var(--sc-ink);font-family:var(--font-editorial-sans,inherit)}
            .kp-sizechart__bar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 12px}
            .kp-sizechart__note{margin:0;font-size:12px;line-height:1.5;opacity:.7}
            .kp-sizechart__units{display:inline-flex;flex:none;padding:3px;border-radius:999px;background:rgba(18,18,18,.07)}
            .kp-sizechart__units button{border:0;border-radius:999px;padding:6px 14px;background:none;font:600 11px/1 inherit;letter-spacing:.1em;text-transform:uppercase;color:inherit;cursor:pointer}
            .kp-sizechart__units button.is-on{background:#121212;color:#fff}
            .kp-sizechart__scroll{overflow-x:auto;border:1px solid var(--sc-line);border-radius:10px;background:#fff}
            .kp-sizechart table{width:100%;min-width:560px;border-collapse:collapse;font-size:14px}
            .kp-sizechart th,.kp-sizechart td{padding:12px 14px;text-align:center;white-space:nowrap}
            .kp-sizechart thead th{background:#121212;color:#F7F5F0;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase}
            .kp-sizechart tbody th{position:sticky;left:0;text-align:left;background:#faf8f4;font-weight:600;border-right:1px solid var(--sc-line)}
            .kp-sizechart thead th:first-child{position:sticky;left:0;text-align:left}
            .kp-sizechart tbody tr+tr th,.kp-sizechart tbody tr+tr td{border-top:1px solid var(--sc-line)}
            .kp-sizechart tbody tr:hover td{background:rgba(194,154,75,.08)}
        </style>
        <script>
            document.addEventListener('click', function (event) {
                var button = event.target.closest('[data-kp-unit]');
                if (!button) { return; }
                var root = button.closest('[data-kp-sizechart]');
                var cm = button.getAttribute('data-kp-unit') === 'cm';
                root.querySelectorAll('[data-kp-unit]').forEach(function (b) { b.classList.toggle('is-on', b === button); });
                root.querySelectorAll('[data-in]').forEach(function (cell) {
                    var value = parseFloat(cell.getAttribute('data-in'));
                    cell.textContent = isNaN(value) ? cell.getAttribute('data-in') : (cm ? (Math.round(value * 2.54 * 10) / 10).toString() : cell.getAttribute('data-in'));
                });
            });
        </script>
        <?php
    }
    ?>
    <div class="kp-sizechart" data-kp-sizechart>
        <div class="kp-sizechart__bar">
            <p class="kp-sizechart__note"><?php echo esc_html((string) ($chart['note'] ?? '')); ?></p>
            <div class="kp-sizechart__units" role="group" aria-label="Units">
                <button type="button" class="is-on" data-kp-unit="in">in</button>
                <button type="button" data-kp-unit="cm">cm</button>
            </div>
        </div>
        <div class="kp-sizechart__scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Size</th>
                        <?php foreach ($chart['sizes'] as $size) : ?><th scope="col"><?php echo esc_html((string) $size); ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html((string) $row['label']); ?><?php echo $all && empty($row['public']) ? ' (hidden)' : ''; ?></th>
                            <?php foreach ($chart['sizes'] as $i => $size) : ?>
                                <?php $value = (string) ($row['values'][$i] ?? ''); ?>
                                <td data-in="<?php echo esc_attr($value); ?>"><?php echo esc_html($value); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/* Admin: Appearance > Size chart --------------------------------------------- */

add_action('admin_menu', static function (): void {
    add_theme_page('Size chart', 'Size chart', 'manage_options', 'kuupsy-size-chart', 'kp_size_chart_admin');
});

function kp_size_chart_admin(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice = '';
    if (isset($_POST['kp_size_chart_nonce']) && wp_verify_nonce((string) $_POST['kp_size_chart_nonce'], 'kp_size_chart')) {
        $post = wp_unslash($_POST);
        $sizes = array_values(array_filter(array_map(static fn ($v): string => sanitize_text_field((string) $v), (array) ($post['sizes'] ?? [])), static fn (string $v): bool => $v !== ''));
        $rows = [];
        foreach ((array) ($post['rows'] ?? []) as $row) {
            $label = sanitize_text_field((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $values = [];
            foreach ($sizes as $i => $unused) {
                $values[] = sanitize_text_field((string) (($row['values'][$i] ?? '')));
            }
            $rows[] = ['label' => $label, 'public' => !empty($row['public']), 'values' => $values];
        }
        update_site_option(KP_SIZE_CHART_OPTION, [
            'sizes' => $sizes,
            'note' => sanitize_text_field((string) ($post['note'] ?? '')),
            'rows' => $rows,
        ]);
        $notice = 'Saved. The size guide on both sites now shows this table.';
    }

    $chart = kp_size_chart();
    $columns = count($chart['sizes']);
    $rows = $chart['rows'];
    for ($i = 0; $i < 3; $i++) {
        $rows[] = ['label' => '', 'public' => false, 'values' => []];
    }
    ?>
    <div class="wrap">
        <h1>Size chart</h1>
        <p>One chart for kuupsy.com and shop.kuupsy.com. Type measurements in <strong>inches</strong>; visitors can switch to centimetres. Tick <em>Show</em> to put a row on the public size guide. To remove a row, clear its name. The last three rows are blank for new rows.</p>
        <?php if ($notice !== '') : ?><div class="notice notice-success"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
        <form method="post">
            <?php wp_nonce_field('kp_size_chart', 'kp_size_chart_nonce'); ?>
            <p><label>Note above the table<br><input type="text" name="note" class="large-text" value="<?php echo esc_attr((string) ($chart['note'] ?? '')); ?>"></label></p>
            <div style="overflow-x:auto">
                <table class="widefat striped" style="min-width:860px">
                    <thead>
                        <tr>
                            <th style="width:60px">Show</th>
                            <th style="width:220px">Measurement</th>
                            <?php foreach ($chart['sizes'] as $i => $size) : ?>
                                <th><input type="text" name="sizes[<?php echo (int) $i; ?>]" value="<?php echo esc_attr((string) $size); ?>" size="4" aria-label="Size"></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r => $row) : ?>
                            <tr>
                                <td><input type="checkbox" name="rows[<?php echo (int) $r; ?>][public]" value="1" <?php checked(!empty($row['public'])); ?>></td>
                                <td><input type="text" name="rows[<?php echo (int) $r; ?>][label]" value="<?php echo esc_attr((string) $row['label']); ?>" class="regular-text" style="width:100%"></td>
                                <?php for ($i = 0; $i < $columns; $i++) : ?>
                                    <td><input type="text" name="rows[<?php echo (int) $r; ?>][values][<?php echo (int) $i; ?>]" value="<?php echo esc_attr((string) ($row['values'][$i] ?? '')); ?>" size="5"></td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="submit"><button type="submit" class="button button-primary">Save size chart</button></p>
        </form>
        <h2>Preview (all rows)</h2>
        <?php kp_size_chart_render(true); ?>
    </div>
    <?php
}
