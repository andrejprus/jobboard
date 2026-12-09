<?php

use App\Http\Controllers\Localization\Admin\LanguageController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.languages')->group(function () {
    Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
    Route::put('/languages/{locale}', [LanguageController::class, 'update'])->where('locale', ManagedLanguage::CODE)->name('languages.update');
    Route::get('/translations/{locale}', [LanguageController::class, 'show'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
    Route::put('/translations/{locale}', [LanguageController::class, 'import'])->where('locale', ManagedLanguage::CODE)->name('translations.import');
});
