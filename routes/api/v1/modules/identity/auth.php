<?php

use App\Http\Controllers\Identity\AccountLanguageController;
use App\Http\Controllers\Identity\AuthController;
use App\Http\Controllers\Identity\ClientTokenController;
use App\Http\Controllers\Identity\PasswordController;
use App\Http\Controllers\Identity\SessionController;
use App\Http\Controllers\Identity\SignInOptionsController;
use App\Http\Controllers\Identity\TwoFactorController;
use App\Http\Controllers\Identity\VerificationController;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use App\Http\Middleware\Identity\RequireBrowserSession;
use App\Http\Middleware\Identity\RequireDeviceToken;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::middleware(RequireBrowserSession::class)->group(function () {
    Route::post('register/candidate', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'candidate')->name('register.candidate');
    Route::post('register/employer', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'employer')->name('register.employer');
    Route::get('sign-in-options', SignInOptionsController::class)->name('sign-in-options');
    Route::post('login', [AuthController::class, 'sessionLogin'])->name('login');
    Route::post('forgot-password', [PasswordController::class, 'requestLink'])->name('password.request');
    Route::post('reset-password', [PasswordController::class, 'reset'])->name('password.update');
});

Route::post('tokens', [ClientTokenController::class, 'storeScoped'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->name('tokens.store');

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
    Route::get('me', [ClientTokenController::class, 'show'])->middleware(RequireApiAbility::class)->name('me');
    Route::delete('tokens/current', [ClientTokenController::class, 'destroy'])
        ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware(RequireDeviceToken::class)->name('tokens.destroy-current');

    Route::middleware(RequireBrowserSession::class.':authenticated')->group(function () {
        Route::patch('preferences/language', AccountLanguageController::class)->name('preferences.language');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('verification/send', [VerificationController::class, 'send'])->name('verification.send');
        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions', [SessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
        Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->where('session', '[a-f0-9]{64}')->name('sessions.destroy');
        Route::get('tokens', [ClientTokenController::class, 'index'])->name('tokens.index');
        Route::delete('tokens/{token}', [ClientTokenController::class, 'destroyOwn'])->where(RouteId::constraints('token'))->name('tokens.destroy');
        Route::get('two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
        Route::post('two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'replaceRecoveryCodes'])->name('two-factor.recovery');
        Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
    });
});
