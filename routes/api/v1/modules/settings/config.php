<?php

use App\Http\Controllers\Settings\JobDetailSectionsController;
use App\Http\Controllers\Settings\PlatformPublicSettingsController;
use App\Http\Controllers\Settings\PublicThemeConfigurationController;
use Illuminate\Support\Facades\Route;

Route::get('/pages/job-details', [JobDetailSectionsController::class, '__invoke'])->name('pages.job-details');
Route::get('/public', PlatformPublicSettingsController::class)->name('public');
Route::get('/theme', PublicThemeConfigurationController::class)->name('theme');
