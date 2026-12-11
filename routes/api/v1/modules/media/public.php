<?php

use App\Http\Controllers\Media\PublicMediaImageController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('media/images/{fingerprint}', PublicMediaImageController::class)
    ->where('fingerprint', '[a-f0-9]{64}')
    ->withoutMiddleware(['throttle:api-v1', EnsureFrontendRequestsAreStateful::class])
    ->middleware('throttle:public-media')->name('media.image');
