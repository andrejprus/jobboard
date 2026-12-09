<?php

use App\Http\Controllers\Api\V1\Account\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->whereNumber('id')->where('hash', '[a-f0-9]{40}')
    ->middleware(['signed:relative', 'throttle:10,1'])->name('verification.verify');

Route::get('/reset-password/{token}', fn () => response()->view('app')->withHeaders([
    'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
]))->where('token', '[a-fA-F0-9]{64}')->name('password.reset');

// Only the API, cookie and storage prefixes and the health check bypass the SPA.
Route::view('/{any?}', 'app')->where('any', '^(?!(?:api|sanctum|storage)(?:/|$)|up$).*$');
