<?php

use App\Http\Controllers\Settings\Candidate\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:settings.own')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/privacy', [SettingsController::class, 'privacy'])->name('privacy.show');
    Route::patch('/privacy', [SettingsController::class, 'updatePrivacy'])->name('privacy.update');
});
