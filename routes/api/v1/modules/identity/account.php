<?php

use App\Http\Controllers\Identity\AuthController;
use App\Http\Controllers\Identity\ClientTokenController;
use App\Http\Controllers\Identity\PasswordController;
use App\Http\Controllers\Identity\SessionController;
use App\Http\Controllers\Identity\VerificationController;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::post('register/candidate', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'candidate')->name('register.candidate');
Route::post('register/employer', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'employer')->name('register.employer');
Route::post('login', [AuthController::class, 'sessionLogin'])->name('login');
Route::post('forgot-password', [PasswordController::class, 'requestLink'])->name('password.request');
Route::post('reset-password', [PasswordController::class, 'reset'])->name('password.update');
Route::post('tokens', [ClientTokenController::class, 'store'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->name('tokens.store');

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, RequireApiAbility::class])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('me', [ClientTokenController::class, 'show'])->name('me');
    Route::delete('tokens/current', [ClientTokenController::class, 'destroy'])->name('tokens.destroy-current');
    Route::post('verification/send', [VerificationController::class, 'send'])->name('verification.send');
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions', [SessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
    Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->where('session', '[a-f0-9]{64}')->name('sessions.destroy');
});
