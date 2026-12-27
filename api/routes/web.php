<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => 'Honey Drops API',
        'version' => 'v1',
        'api' => url('/api/v1'),
        'health' => url('/up'),
    ]);
});
