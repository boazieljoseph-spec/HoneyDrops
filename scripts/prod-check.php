<?php
// Temporary production diagnostic. Upload to public_html/prepare/_check.php,
// open https://honeydropsonline.com/prepare/_check.php, then DELETE it.

header('Content-Type: text/plain; charset=utf-8');

$root = __DIR__;
$api = $root.'/api';

echo "PHP: ".PHP_VERSION."\n\n";

echo "== Extensions ==\n";
foreach (['mbstring', 'pdo_sqlite', 'sqlite3', 'openssl', 'fileinfo', 'curl', 'xml', 'dom', 'ctype', 'tokenizer'] as $ext) {
    echo str_pad($ext, 12).': '.(extension_loaded($ext) ? 'yes' : 'NO')."\n";
}
echo 'mb_split    : '.(function_exists('mb_split') ? 'yes' : 'NO')."\n\n";

echo "== Files ==\n";
foreach ([
    $api.'/vendor/autoload.php',
    $api.'/.env',
    $api.'/bootstrap/app.php',
    $root.'/index.php',
    $api.'/public/index.html',
] as $file) {
    echo str_pad(str_replace($root, '', $file), 34).': '.(is_file($file) ? 'yes' : 'NO')."\n";
}

echo "\n== Writable dirs ==\n";
foreach ([
    $api.'/storage',
    $api.'/storage/logs',
    $api.'/storage/framework/sessions',
    $api.'/storage/framework/views',
    $api.'/storage/framework/cache',
    $api.'/bootstrap/cache',
] as $dir) {
    echo str_pad(str_replace($root, '', $dir), 34).': '.(is_writable($dir) ? 'yes' : 'NO')."\n";
}
echo 'cached config present: '.(is_file($api.'/bootstrap/cache/config.php') ? 'YES (delete it)' : 'no')."\n\n";

echo "== Database ==\n";
$env = @file_get_contents($api.'/.env') ?: '';
$get = static function (string $key) use ($env): string {
    return preg_match('/^'.$key.'=(.*)$/m', $env, $m) ? trim($m[1]) : '';
};
$connection = $get('DB_CONNECTION');
$sqlite = $get('DB_SQLITE_DATABASE');
echo 'DB_CONNECTION: '.$connection."\n";
echo 'DB_SQLITE_DATABASE: '.$sqlite."\n";

if ($connection === 'sqlite') {
    $path = ($sqlite !== '' && $sqlite[0] === '/') ? $sqlite : $api.'/'.ltrim($sqlite, '/');
    echo 'SQLite file path: '.$path."\n";
    echo 'exists: '.(is_file($path) ? 'yes' : 'NO').', readable: '.(is_readable($path) ? 'yes' : 'NO').', writable: '.(is_writable($path) ? 'yes' : 'NO')."\n";

    if (is_file($path) && extension_loaded('pdo_sqlite')) {
        try {
            $pdo = new PDO('sqlite:'.$path);
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
            echo 'tables: '.implode(', ', $tables)."\n";
            if (in_array('languages', $tables, true)) {
                echo 'languages rows: '.$pdo->query('SELECT COUNT(*) FROM languages')->fetchColumn()."\n";
            }
        } catch (Throwable $e) {
            echo 'DB ERROR: '.$e->getMessage()."\n";
        }
    }
}

echo "\n== Last laravel.log lines ==\n";
$log = $api.'/storage/logs/laravel.log';
if (is_file($log)) {
    $lines = @file($log, FILE_IGNORE_NEW_LINES) ?: [];
    echo implode("\n", array_slice($lines, -15))."\n";
} else {
    echo "laravel.log not found\n";
}
