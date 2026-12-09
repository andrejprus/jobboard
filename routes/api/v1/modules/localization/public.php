<?php

use App\Http\Controllers\Localization\Admin\LanguageController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::get('languages', [LanguageController::class, 'publicLanguages'])->name('languages.index');

Route::get('translations/{locale}', [LanguageController::class, 'publicTranslations'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
