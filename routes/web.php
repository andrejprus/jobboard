<?php

use App\Http\Controllers\Identity\VerificationController;
use App\Http\Controllers\Jobs\Web\JobDiscoveryPageController;
use App\Http\Controllers\Jobs\Web\JobPageController;
use App\Http\Middleware\Localization\UseManagedLanguage;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->where(RouteId::constraints('id'))->where('hash', '[a-f0-9]{40}')
    ->middleware(['signed:relative', 'throttle:10,1'])->name('verification.verify');

Route::middleware(UseManagedLanguage::class)->group(function () {
    Route::get('/email/verified', fn () => response()->view('app', [
        'noIndex' => true,
        'emailVerificationComplete' => session('identity_email_verified') === true,
    ])->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']));

    Route::get('/reset-password/{token}', fn () => response()->view('app', ['noIndex' => true])->withHeaders([
        'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
    ]))->where('token', '[a-fA-F0-9]{64}')->name('password.reset');

    Route::get('/job-categories/{kind?}/{entry?}', JobDiscoveryPageController::class)
        ->whereIn('kind', ['categories', 'subcategories', 'professions'])
        ->where(RouteId::constraints('entry'))->name('web.discovery.taxonomy');
    Route::get('/job-locations/{kind?}/{entry?}', JobDiscoveryPageController::class)
        ->whereIn('kind', ['countries', 'regions', 'cities'])
        ->where(RouteId::constraints('entry'))->name('web.discovery.geography');

    Route::get('/{directory}/{unmatched}', fn () => response()->view('app', ['noIndex' => true], 404))
        ->whereIn('directory', ['job-categories', 'job-locations'])->where('unmatched', '.+');

    Route::get('/jobs/{slug}', JobPageController::class)->name('web.jobs.show');
    Route::view('/candidates/{candidate}', 'app', ['noIndex' => true])->where(RouteId::constraints('candidate'));
    Route::view('/{cabinet}/{path?}', 'app', ['noIndex' => true])
        ->whereIn('cabinet', ['admin', 'candidate', 'employer', 'account', 'login', 'register', 'profile', 'chat', 'forgot-password', 'reset-password', 'verify-email'])
        ->where('path', '.*');

    // Only the API, cookie and storage prefixes and the health check bypass the SPA.
    Route::view('/{any?}', 'app')->where('any', '^(?!(?:api|sanctum|storage)(?:/|$)|up$).*$');
});
