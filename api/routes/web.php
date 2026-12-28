<?php

use Illuminate\Support\Facades\Route;

/*
| The built React site is served from public/index.html. When the project is
| placed in a sub-folder (for example XAMPP htdocs/honeydrops) the client
| needs the base path to reach /assets and /api. Inject it into the HTML.
*/
$serveFrontend = static function () {
    $frontend = public_path('index.html');

    if (! is_file($frontend)) {
        return response()->json([
            'name' => 'Honey Drops API',
            'version' => 'v1',
            'api' => url('/api/v1'),
            'health' => url('/up'),
        ]);
    }

    $base = rtrim(request()->getBaseUrl(), '/');
    $html = (string) file_get_contents($frontend);

    // Prefix root-absolute asset/icon links with the app base path.
    $html = preg_replace('/(src|href)="\/(?!\/)/', '$1="'.$base.'/', $html);

    $script = '<script>window.__HD_BASE__='.json_encode($base).';</script>';
    $html = preg_replace('/<head>/i', '<head>'.$script, $html, 1);

    return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
};

Route::get('/', $serveFrontend);

Route::get('/{path}', $serveFrontend)->where('path', '^(?!api(?:/|$)|up(?:/|$)).*');
