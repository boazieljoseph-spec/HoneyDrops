<?php
// Temporary diagnostic for the admin books status 500 on GoDaddy.
// Upload to public_html/prepare/_diag.php, open it in the browser, then DELETE it.

use Illuminate\Foundation\Application;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "PHP: ".PHP_VERSION."\n\n";
echo "finfo_class: ".(class_exists('finfo') ? 'yes' : 'NO')."\n";
echo "finfo_open: ".(function_exists('finfo_open') ? 'yes' : 'NO')."\n";
echo "mime_content_type: ".(function_exists('mime_content_type') ? 'yes' : 'NO')."\n\n";

try {
    $service = app(App\Services\Books\MonthlyBookService::class);
    $data = $service->status(2026, 12);

    echo "status OK. languages: ".count($data['languages'])."\n";
} catch (Throwable $e) {
    echo "status FAILED\n";
    echo get_class($e).": ".$e->getMessage()."\n";
    echo $e->getTraceAsString()."\n";
}

echo "\n--- BookExtrasService::statusFor ---\n";

try {
    $extras = app(App\Services\Books\BookExtrasService::class);
    $rows = $extras->statusFor('en', 'DEC2026');

    echo "statusFor OK. cover exists: ".($rows['cover']['exists'] ? 'yes' : 'no')."\n";
} catch (Throwable $e) {
    echo "statusFor FAILED\n";
    echo get_class($e).": ".$e->getMessage()."\n";
    echo $e->getTraceAsString()."\n";
}