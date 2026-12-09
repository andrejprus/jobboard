<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\V1\Account\PasswordController;
use App\Http\Controllers\Api\V1\Account\SessionController;
use App\Http\Controllers\Api\V1\Account\VerificationController;
use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;

Route::post('register/candidate', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'candidate')->name('register.candidate');
Route::post('register/employer', [AuthController::class, 'sessionRegister'])->defaults('signup_audience', 'employer')->name('register.employer');
Route::post('login', [AuthController::class, 'sessionLogin'])->name('login');
Route::post('forgot-password', [PasswordController::class, 'requestLink'])->name('password.request');
Route::post('reset-password', [PasswordController::class, 'reset'])->name('password.update');

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
    Route::post('verification/send', [VerificationController::class, 'send'])->name('verification.send');
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions', [SessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
    Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->where('session', '[a-f0-9]{64}')->name('sessions.destroy');
});
