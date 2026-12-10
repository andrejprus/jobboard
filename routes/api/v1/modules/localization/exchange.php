<?php

use App\Enums\Localization\TranslationPermission;
use App\Http\Controllers\TranslationManagement\TranslationExchangeController;
use Illuminate\Support\Facades\Route;

Route::prefix('translation-workspace/exchange')->name('translation-workspace.exchange.')->group(function (): void {
    Route::post('/import', [TranslationExchangeController::class, 'import'])
        ->can(TranslationPermission::Import->value)->name('import');
    Route::get('/export', [TranslationExchangeController::class, 'export'])
        ->can(TranslationPermission::Export->value)->name('export');
});
