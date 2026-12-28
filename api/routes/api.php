<?php

use App\Http\Controllers\Api\V1\Admin\AdminBookController;
use App\Http\Controllers\Api\V1\Admin\AdminDevotionController;
use App\Http\Controllers\Api\V1\Admin\AdminUploadController;
use App\Http\Controllers\Api\V1\Admin\AuthController;
use App\Http\Controllers\Api\V1\DevotionController;
use App\Http\Controllers\Api\V1\DownloadController;
use App\Http\Controllers\Api\V1\EditorsMessageController;
use App\Http\Controllers\Api\V1\LanguageController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public content API
    Route::get('languages', [LanguageController::class, 'index']);

    Route::get('devotions', [DevotionController::class, 'index']);
    Route::get('devotions/today', [DevotionController::class, 'today']);
    Route::get('devotions/calendar', [DevotionController::class, 'calendar']);
    Route::get('devotions/{date}', [DevotionController::class, 'show'])->where('date', '\d{4}-\d{2}-\d{2}');

    Route::get('editors-message', [EditorsMessageController::class, 'index']);
    Route::get('editors-message/{monthYear}', [EditorsMessageController::class, 'show'])->where('monthYear', '[A-Za-z0-9-]+');

    Route::get('downloads', [DownloadController::class, 'index']);
    Route::get('downloads/{year}/{month}/{language}', [DownloadController::class, 'show'])
        ->where(['year' => '\d{4}', 'month' => '\d{1,2}', 'language' => '[A-Za-z]{2,5}']);

    // Admin API (JWT)
    Route::prefix('admin')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

        Route::middleware('jwt.auth')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);

            Route::get('devotions', [AdminDevotionController::class, 'index']);
            Route::get('devotions/{date}', [AdminDevotionController::class, 'show'])->where('date', '\d{4}-\d{2}-\d{2}');
            Route::post('devotions/{date}/translate', [AdminDevotionController::class, 'translate'])->where('date', '\d{4}-\d{2}-\d{2}')->middleware('throttle:10,1');
            Route::post('devotions', [AdminDevotionController::class, 'store']);
            Route::put('devotions/{date}', [AdminDevotionController::class, 'update'])->where('date', '\d{4}-\d{2}-\d{2}');

            Route::get('uploads', [AdminUploadController::class, 'index']);
            Route::post('uploads', [AdminUploadController::class, 'store']);
            Route::get('uploads/{upload}', [AdminUploadController::class, 'show']);
            Route::post('uploads/{upload}/import', [AdminUploadController::class, 'import']);

            Route::get('books/status', [AdminBookController::class, 'status']);
            Route::post('books/generate', [AdminBookController::class, 'generate']);
            Route::post('books/html', [AdminBookController::class, 'bookHtml']);
            Route::post('books/upload', [AdminBookController::class, 'upload']);
            Route::post('books/extras', [AdminBookController::class, 'saveExtras']);
            Route::post('books/editor', [AdminBookController::class, 'saveEditor']);
        });
    });
});
