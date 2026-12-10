<?php

use App\Enums\Localization\TranslationPermission;
use App\Http\Controllers\Localization\Admin\LanguageController;
use App\Http\Controllers\Localization\Admin\TranslatorGrantController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:'.TranslationPermission::ManageLanguages->value)->group(function () {
    Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
    Route::put('/languages/{locale}', [LanguageController::class, 'update'])->where('locale', ManagedLanguage::CODE)->name('languages.update');
});

Route::middleware('can:admin.languages')->group(function () {
    Route::get('/translations/{locale}', [LanguageController::class, 'show'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
    Route::put('/translations/{locale}', [LanguageController::class, 'import'])->where('locale', ManagedLanguage::CODE)->name('translations.import');
});

Route::put('/translation-grants/{user}', [TranslatorGrantController::class, 'update'])
    ->whereNumber('user')->middleware('can:'.TranslationPermission::ManageSettings->value)->name('translation-grants.update');

Route::group([], __DIR__.'/terminology.php');
