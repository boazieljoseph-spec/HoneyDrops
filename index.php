<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// This project-root front controller lets the whole project folder run
// directly from XAMPP htdocs (as a sub-folder or as the document root).
// The Laravel application itself stays protected inside api/.

if (file_exists($maintenance = __DIR__.'/api/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/api/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/api/bootstrap/app.php';

$app->handleRequest(Request::capture());
