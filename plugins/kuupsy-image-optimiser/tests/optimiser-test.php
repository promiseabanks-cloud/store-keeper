<?php
// Plain-PHP check of the optimiser's decisions, with a GD-backed stand-in for WordPress's image editor.
// Run: php tests/optimiser-test.php
declare(strict_types=1);

define('ABSPATH', __DIR__);
$GLOBALS['opts'] = [];
$GLOBALS['filters'] = [];
class WP_Error { public function __construct(public string $c = '', public string $m = '') {} }
function is_wp_error($v) { return $v instanceof WP_Error; }
function get_site_option($k, $d = false) { return $GLOBALS['opts'][$k] ?? $d; }
function update_site_option($k, $v) { $GLOBALS['opts'][$k] = $v; return true; }
function add_filter($t, $cb, $p = 10, $a = 1) { $GLOBALS['filters'][$t][] = $cb; }
function add_action($t, $cb) {}
function is_admin() { return false; }
function wp_image_editor_supports($a) { return function_exists('imagewebp'); }
function wp_raise_memory_limit($c) {}
function wp_unique_filename($dir, $name) { $i = 1; $base = pathinfo($name, PATHINFO_FILENAME); $ext = pathinfo($name, PATHINFO_EXTENSION); $n = $name; while (file_exists("$dir/$n")) { $n = "$base-" . $i++ . ".$ext"; } return $n; }
class FakeEditor {
    private $im; private int $q = 82;
    public function __construct(private string $file) { $mime = mime_content_type($file); $this->im = $mime === 'image/png' ? imagecreatefrompng($file) : imagecreatefromjpeg($file); }
    public function get_size() { return ['width' => imagesx($this->im), 'height' => imagesy($this->im)]; }
    public function resize($w, $h, $crop) { $sx = imagesx($this->im); $sy = imagesy($this->im); $r = min($w / $sx, $h / $sy); $nw = (int) round($sx * $r); $nh = (int) round($sy * $r); $n = imagescale($this->im, $nw, $nh); $this->im = $n; return true; }
    public function set_quality($q) { $this->q = $q; return true; }
    public function save($path, $mime) { imagewebp($this->im, $path, $this->q); return ['path' => $path]; }
}
function wp_get_image_editor($file) { return is_file($file) ? new FakeEditor($file) : new WP_Error('x'); }
require __DIR__ . '/../kuupsy-image-optimiser.php';

function ok(bool $c, string $m) { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } echo "ok  $m\n"; }

$dir = sys_get_temp_dir() . '/kio-' . getmypid(); mkdir($dir);
function photo(string $path, int $w, int $h, string $type = 'jpeg') {
    $im = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y += 4) { $c = imagecolorallocate($im, ($y * 255 / $h) | 0, 90, 140); imagefilledrectangle($im, 0, $y, $w, $y + 4, $c); }
    for ($i = 0; $i < 600; $i++) { imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255))); }
    $type === 'png' ? imagepng($im, $path) : imagejpeg($im, $path, 95);
}

// 1. A large JPEG becomes a smaller, resized WebP and the original is removed.
photo("$dir/gown.jpg", 3600, 2400);
$r = Kuupsy_Image_Optimiser::handleUpload(['file' => "$dir/gown.jpg", 'url' => 'https://x.test/u/gown.jpg', 'type' => 'image/jpeg'], 'upload');
ok($r['type'] === 'image/webp', 'type is webp');
ok(str_ends_with($r['file'], 'gown.webp') && is_file($r['file']), 'webp file written');
ok(!is_file("$dir/gown.jpg"), 'original removed');
ok($r['url'] === 'https://x.test/u/gown.webp', 'url points at the webp');
[$w, $h] = getimagesize($r['file']);
ok(max($w, $h) === 2400, "long side limited to 2400 (got $w x $h)");
$stats = get_site_option('kuupsy_imgopt_stats');
ok($stats['count'] === 1 && $stats['after'] < $stats['before'], 'savings counted');

// 2. PNGs convert too.
photo("$dir/logo.png", 800, 600, 'png');
$r = Kuupsy_Image_Optimiser::handleUpload(['file' => "$dir/logo.png", 'url' => 'https://x.test/u/logo.png', 'type' => 'image/png'], 'upload');
ok($r['type'] === 'image/webp' && is_file("$dir/logo.webp"), 'png converted');

// 3. Other types, errors and sideloads are untouched.
file_put_contents("$dir/a.gif", 'GIF89a');
$gif = ['file' => "$dir/a.gif", 'url' => 'u/a.gif', 'type' => 'image/gif'];
ok(Kuupsy_Image_Optimiser::handleUpload($gif, 'upload') === $gif, 'gif untouched');
$err = ['error' => 'nope'];
ok(Kuupsy_Image_Optimiser::handleUpload($err, 'upload') === $err, 'error passes through');
photo("$dir/side.jpg", 400, 300);
$side = ['file' => "$dir/side.jpg", 'url' => 'u/side.jpg', 'type' => 'image/jpeg'];
ok(Kuupsy_Image_Optimiser::handleUpload($side, 'sideload') === $side && is_file("$dir/side.jpg"), 'sideload untouched');

// 4. Switched off: untouched.
update_site_option('kuupsy_imgopt', ['enabled' => 0]);
ok(Kuupsy_Image_Optimiser::handleUpload($side, 'upload') === $side, 'disabled means untouched');
update_site_option('kuupsy_imgopt', ['enabled' => 1, 'quality' => 100, 'max' => 1000]);
ok(Kuupsy_Image_Optimiser::settings()['quality'] === 100 && Kuupsy_Image_Optimiser::settings()['max'] === 1000, 'settings read back');
update_site_option('kuupsy_imgopt', ['quality' => 5, 'max' => 99999]);
ok(Kuupsy_Image_Optimiser::settings()['quality'] === 60 && Kuupsy_Image_Optimiser::settings()['max'] === 4000, 'settings clamped');

// 5. A name clash gets a unique name, never overwrites.
update_site_option('kuupsy_imgopt', []);
photo("$dir/dup.jpg", 500, 500); file_put_contents("$dir/dup.webp", 'existing');
$r = Kuupsy_Image_Optimiser::handleUpload(['file' => "$dir/dup.jpg", 'url' => 'u/dup.jpg', 'type' => 'image/jpeg'], 'upload');
ok(file_get_contents("$dir/dup.webp") === 'existing' && str_ends_with($r['file'], 'dup-1.webp'), 'existing file not overwritten');

// 6. Filters.
ok(Kuupsy_Image_Optimiser::quality(90, 'image/webp') === 82 && Kuupsy_Image_Optimiser::quality(90, 'image/jpeg') === 90, 'quality filter only for webp');
$f = Kuupsy_Image_Optimiser::outputFormat([]);
ok($f['image/jpeg'] === 'image/webp' && $f['image/png'] === 'image/webp', 'sub-sizes output webp');
echo "all good\n";
