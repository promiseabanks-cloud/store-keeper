<?php
/**
 * Plugin Name: Kuupsy Image Optimiser
 * Description: Every JPEG or PNG uploaded is resized to a sensible maximum, converted to WebP and compressed on the way in, so product photos stay sharp but light. Works as a normal plugin or as a must-use plugin.
 * Version: 1.0.0
 * Requires PHP: 8.0
 * Author: Kuupsy
 *
 * Deliberately NOT "Network: true": it is enabled per site (or dropped into
 * mu-plugins, which needs no activation).
 */

defined('ABSPATH') || exit;

if (!class_exists('Kuupsy_Image_Optimiser', false)) {
    final class Kuupsy_Image_Optimiser
    {
        public const OPTION = 'kuupsy_imgopt';
        public const STATS = 'kuupsy_imgopt_stats';

        /** @return array{enabled:int,quality:int,max:int} */
        public static function settings(): array
        {
            $saved = get_site_option(self::OPTION, []);
            $saved = is_array($saved) ? $saved : [];

            return [
                'enabled' => array_key_exists('enabled', $saved) ? (int) (bool) $saved['enabled'] : 1,
                'quality' => max(60, min(100, (int) ($saved['quality'] ?? 82))),
                'max' => max(1000, min(4000, (int) ($saved['max'] ?? 2400))),
            ];
        }

        public static function boot(): void
        {
            add_filter('wp_handle_upload', [self::class, 'handleUpload'], 20, 2);
            add_filter('wp_editor_set_quality', [self::class, 'quality'], 20, 2);
            add_filter('big_image_size_threshold', [self::class, 'threshold'], 20);
            add_filter('image_editor_output_format', [self::class, 'outputFormat'], 20);

            if (is_admin()) {
                add_action('admin_menu', [self::class, 'menu']);
            }
        }

        public static function webpSupported(): bool
        {
            return function_exists('wp_image_editor_supports')
                && wp_image_editor_supports(['mime_type' => 'image/webp']);
        }

        private static function active(): bool
        {
            return self::settings()['enabled'] === 1 && self::webpSupported();
        }

        /** @param mixed $value */
        public static function quality($value, string $mime = '')
        {
            return $mime === 'image/webp' && self::settings()['enabled'] === 1 ? self::settings()['quality'] : $value;
        }

        /** @param mixed $value */
        public static function threshold($value)
        {
            return self::settings()['enabled'] === 1 ? self::settings()['max'] : $value;
        }

        /**
         * Smaller sizes of any JPEG or PNG come out as WebP as well.
         *
         * @param array<string,string> $formats
         * @return array<string,string>
         */
        public static function outputFormat($formats)
        {
            $formats = is_array($formats) ? $formats : [];
            if (self::active()) {
                $formats['image/jpeg'] = 'image/webp';
                $formats['image/png'] = 'image/webp';
            }

            return $formats;
        }

        /**
         * Runs for every file added to the media library. Any problem leaves the
         * upload exactly as it came in: optimising must never lose a photo.
         *
         * @param array<string,mixed> $upload
         * @return array<string,mixed>
         */
        public static function handleUpload($upload, $context = 'upload')
        {
            try {
                if (!is_array($upload) || isset($upload['error']) || $context !== 'upload' || !self::active()) {
                    return $upload;
                }

                $type = (string) ($upload['type'] ?? '');
                $file = (string) ($upload['file'] ?? '');
                if (!in_array($type, ['image/jpeg', 'image/png'], true) || $file === '' || !is_file($file)) {
                    return $upload;
                }

                $settings = self::settings();
                $result = self::convert($file, $settings['quality'], $settings['max']);
                if ($result === null) {
                    return $upload;
                }

                $oldName = basename($file);
                $newName = basename($result['file']);
                if (!@unlink($file)) {
                    // Could not remove the original: keep both rather than risk a dangling record.
                    @unlink($result['file']);

                    return $upload;
                }

                $upload['file'] = $result['file'];
                $upload['url'] = isset($upload['url']) ? str_replace($oldName, $newName, (string) $upload['url']) : $upload['url'];
                $upload['type'] = 'image/webp';
                self::count($result['before'], $result['after']);
            } catch (\Throwable $error) {
                return $upload;
            }

            return $upload;
        }

        /**
         * @return array{file:string,before:int,after:int}|null null when the file should stay as it is
         */
        public static function convert(string $path, int $quality, int $max): ?array
        {
            if (function_exists('wp_raise_memory_limit')) {
                wp_raise_memory_limit('image');
            }

            $editor = wp_get_image_editor($path);
            if (is_wp_error($editor)) {
                return null;
            }

            if (method_exists($editor, 'maybe_exif_rotate')) {
                $editor->maybe_exif_rotate();
            }

            $resized = false;
            $size = $editor->get_size();
            if (is_array($size) && max((int) $size['width'], (int) $size['height']) > $max) {
                $done = $editor->resize($max, $max, false);
                $resized = !is_wp_error($done);
            }

            $editor->set_quality($quality);

            $dir = dirname($path);
            // The original is deleted right after, so reuse its name when nothing else has it;
            // WordPress's own unique-name check would add "-1" because the original still exists.
            $name = pathinfo($path, PATHINFO_FILENAME) . '.webp';
            if (file_exists($dir . '/' . $name)) {
                $name = wp_unique_filename($dir, $name);
            }
            $saved = $editor->save($dir . '/' . $name, 'image/webp');
            if (is_wp_error($saved) || !isset($saved['path']) || !is_file($saved['path'])) {
                return null;
            }

            $before = (int) filesize($path);
            $after = (int) filesize($saved['path']);

            // Only keep the WebP when it really is lighter (or the photo had to shrink anyway).
            if ($after <= 0 || ($after >= $before && !$resized)) {
                @unlink($saved['path']);

                return null;
            }

            return ['file' => (string) $saved['path'], 'before' => $before, 'after' => $after];
        }

        private static function count(int $before, int $after): void
        {
            $stats = get_site_option(self::STATS, []);
            $stats = is_array($stats) ? $stats : [];
            $stats['count'] = (int) ($stats['count'] ?? 0) + 1;
            $stats['before'] = (int) ($stats['before'] ?? 0) + $before;
            $stats['after'] = (int) ($stats['after'] ?? 0) + $after;
            update_site_option(self::STATS, $stats);
        }

        public static function menu(): void
        {
            add_options_page('Image optimiser', 'Image optimiser', 'manage_options', 'kuupsy-image-optimiser', [self::class, 'page']);
        }

        private static function megabytes(int $bytes): string
        {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        public static function page(): void
        {
            if (!current_user_can('manage_options')) {
                return;
            }

            $notice = '';
            if (isset($_POST['kuupsy_imgopt_save']) && check_admin_referer('kuupsy_imgopt')) {
                update_site_option(self::OPTION, [
                    'enabled' => empty($_POST['enabled']) ? 0 : 1,
                    'quality' => max(60, min(100, (int) ($_POST['quality'] ?? 82))),
                    'max' => max(1000, min(4000, (int) ($_POST['max'] ?? 2400))),
                ]);
                $notice = 'Saved.';
            }

            $settings = self::settings();
            $stats = get_site_option(self::STATS, []);
            $stats = is_array($stats) ? $stats : [];
            $before = (int) ($stats['before'] ?? 0);
            $after = (int) ($stats['after'] ?? 0);
            $supported = self::webpSupported();
            ?>
            <div class="wrap">
                <h1>Image optimiser</h1>
                <?php if ($notice !== '') : ?><div class="notice notice-success"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
                <p>New JPEG and PNG uploads are resized, converted to WebP and compressed automatically. This applies to every site in the network. Photos already in the library are left alone, so existing pages keep working.</p>
                <?php if (!$supported) : ?>
                    <div class="notice notice-error inline"><p>This server cannot write WebP, so nothing is being converted. Ask the host to enable WebP in GD or Imagick.</p></div>
                <?php endif; ?>
                <form method="post">
                    <?php wp_nonce_field('kuupsy_imgopt'); ?>
                    <table class="form-table" role="presentation">
                        <tr><th scope="row">Optimise new uploads</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked($settings['enabled'], 1); ?>> On</label></td></tr>
                        <tr><th scope="row"><label for="q">Quality</label></th><td><input id="q" type="number" name="quality" min="60" max="100" value="<?php echo (int) $settings['quality']; ?>" class="small-text"> <span class="description">82 is visually identical to the original for fashion photos and about a third of the size. 100 keeps every detail but files stay large.</span></td></tr>
                        <tr><th scope="row"><label for="m">Longest side (px)</label></th><td><input id="m" type="number" name="max" min="1000" max="4000" step="100" value="<?php echo (int) $settings['max']; ?>" class="small-text"> <span class="description">Photos larger than this are scaled down. 2400 stays sharp on large and retina screens.</span></td></tr>
                    </table>
                    <p class="submit"><button class="button button-primary" name="kuupsy_imgopt_save" value="1">Save</button></p>
                </form>
                <h2>So far</h2>
                <p><?php
                if ((int) ($stats['count'] ?? 0) === 0) {
                    echo 'No photos converted yet.';
                } else {
                    $saved = max(0, $before - $after);
                    printf(
                        '%1$d photos converted. %2$s became %3$s (%4$d%% saved).',
                        (int) $stats['count'],
                        esc_html(self::megabytes($before)),
                        esc_html(self::megabytes($after)),
                        $before > 0 ? (int) round($saved / $before * 100) : 0
                    );
                }
                ?></p>
            </div>
            <?php
        }
    }

    Kuupsy_Image_Optimiser::boot();
}
