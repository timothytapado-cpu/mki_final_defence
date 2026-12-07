<?php
/**
 * Saves every product photo from the Top Tokyo Grocers store (Shopify CDN) into
 * assets/images/products/, so the catalog shows photos even without internet.
 * The app uses a local copy automatically when one exists (see product_image()).
 *
 * Run once from the project folder (XAMPP's PHP):
 *   C:\xampp\php\php.exe tools\download_product_images.php
 * It reads the photo addresses from the database, so open the site once first.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/config/config.php';

$dir = APP_ROOT . '/assets/images/products';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(1);
}

$rows = q("SELECT item_id, name, image_url FROM items WHERE image_url LIKE 'http%' ORDER BY item_id");
$ctx = stream_context_create([
    'http' => ['timeout' => 30, 'header' => "User-Agent: Mozilla/5.0 (MKI catalog image download)\r\nAccept: image/jpeg,image/png,image/webp,*/*\r\n"],
]);
$saved = 0;
$failed = [];
foreach ($rows as $r) {
    $file = basename((string) parse_url($r['image_url'], PHP_URL_PATH));
    $target = $dir . '/' . $file;
    if ($file === '' || is_file($target)) {
        continue;
    }
    $data = @file_get_contents($r['image_url'], false, $ctx);
    if ($data === false || strlen($data) < 500) {
        $failed[] = $r['name'];
        echo "  failed  {$r['name']}\n";
        continue;
    }
    file_put_contents($target, $data);
    $saved++;
    echo "  saved   {$file}\n";
}
echo "\nDone: {$saved} photo(s) saved to assets/images/products" . ($failed ? ', ' . count($failed) . ' failed (check your internet connection and run again).' : '.') . "\n";
