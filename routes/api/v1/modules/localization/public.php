<?php

use App\Http\Controllers\Localization\Admin\LanguageController;
use App\Http\Controllers\Localization\PublicEnumController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::get('languages', [LanguageController::class, 'publicLanguages'])->name('languages.index');

Route::get('translations/{locale}', [LanguageController::class, 'publicTranslations'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
Route::get('translations-manifest/{locale}', [LanguageController::class, 'manifest'])->where('locale', ManagedLanguage::CODE)->name('translations.manifest');

Route::get('enums', [PublicEnumController::class, 'index'])->name('enums.index');
Route::get('enums/{enumGroup}', [PublicEnumController::class, 'show'])->name('enums.show');
