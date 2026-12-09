<?php

use App\Http\Controllers\Settings\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:admin.settings')->name('settings.show');

Route::patch('/settings', [SettingsController::class, 'update'])->middleware('can:admin.settings')->name('settings.update');
