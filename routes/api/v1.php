<?php

use App\Enums\BusinessModule;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1')->name('taxonomy.')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(fn () => BusinessModule::JobCategories->mount('api'));
Route::prefix('v1')->name('geography.')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(fn () => BusinessModule::Geography->mount('api'));
Route::prefix('v1/account')->name('account.')->group(base_path('routes/api/v1/account.php'));
Route::prefix('v1/auth')->name('auth.')->group(fn () => BusinessModule::Identity->mount('auth'));
Route::prefix('v1/auth')->name('auth.')->group(fn () => BusinessModule::Avatars->mount('auth'));
Route::prefix('v1/auth')->name('auth.')->group(fn () => BusinessModule::Media->mount('auth'));
Route::prefix('v1/public')->name('audience.public.')->group(base_path('routes/api/v1/audience/public.php'));
Route::prefix('v1/config')->name('config.')->group(fn () => BusinessModule::Settings->mount('config'));

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, RequireApiAbility::class])->group(function () {
    BusinessModule::Messaging->mount('authenticated');
    require base_path('routes/api/v1/audience/candidate-access.php');
    require base_path('routes/api/v1/audience/employer-access.php');

    $manifests = [
        'candidate' => ['candidate', 'candidate-interviews', 'candidate-resume-extensions', 'candidate-preferences'],
        'employer' => ['employer', 'job-form'],
        'admin' => ['admin'],
    ];
    foreach ($manifests as $audience => $files) {
        Route::prefix("v1/{$audience}")->middleware("role:{$audience}")->name("audience.{$audience}.")
            ->group(function () use ($files) {
                foreach ($files as $file) {
                    require base_path("routes/api/v1/audience/{$file}.php");
                }
            });
    }
});
