<?php

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Http\Controllers\TranslationManagement\ProviderSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['can:'.TranslationPermission::ManageProviders->value, 'throttle:20,1,translation-provider-settings'])
    ->prefix('translation-workspace/provider-settings/'.TranslationProvider::DeepL->value)
    ->name('translation-workspace.provider-settings.deepl.')
    ->group(function (): void {
        Route::get('/', [ProviderSettingsController::class, 'show'])->name('show');
        Route::put('/', [ProviderSettingsController::class, 'update'])->name('update');
        Route::delete('/', [ProviderSettingsController::class, 'remove'])->name('remove');
        Route::post('/restore-environment', [ProviderSettingsController::class, 'restoreEnvironment'])->name('restore-environment');
    });
