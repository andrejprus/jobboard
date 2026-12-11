<?php

use App\Http\Controllers\Settings\Admin\JobDetailSectionsController;
use App\Http\Controllers\Settings\Admin\PlatformQualityController;
use App\Http\Controllers\Settings\Admin\SettingsController;
use App\Http\Controllers\Settings\Admin\SystemDatasetSyncController;
use App\Http\Controllers\Settings\Admin\ThemeController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:admin.settings')->name('settings.show');

Route::patch('/settings', [SettingsController::class, 'update'])->middleware('can:admin.settings')->name('settings.update');

Route::get('/system-data', [SettingsController::class, 'systemData'])->middleware('can:admin.settings')->name('system-data.show');

Route::get('/platform-quality', PlatformQualityController::class)->middleware('can:admin.quality')->name('platform-quality.show');

Route::middleware('can:admin.settings')->group(function () {
    Route::get('/system-data/{dataset}/preview', [SystemDatasetSyncController::class, 'preview'])->name('system-data.preview');
    Route::post('/system-data/{dataset}/sync', [SystemDatasetSyncController::class, 'sync'])->name('system-data.sync');
    Route::get('/themes', [ThemeController::class, 'show'])->name('themes.show');
    Route::patch('/themes', [ThemeController::class, 'update'])->name('themes.update');
    Route::post('/themes/publish', [ThemeController::class, 'publish'])->name('themes.publish');
    Route::post('/themes/restore', [ThemeController::class, 'restore'])->name('themes.restore');
    Route::get('/page-sections/job-details', [JobDetailSectionsController::class, 'show'])->name('page-sections.job-details.show');
    Route::patch('/page-sections/job-details', [JobDetailSectionsController::class, 'update'])->name('page-sections.job-details.update');
});
