<?php

use App\Enums\Localization\TranslationPermission;
use App\Http\Controllers\Localization\Admin\TerminologyController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:'.TranslationPermission::View->value)
    ->prefix('translation-terminology')->name('translation-terminology.')->group(function (): void {
        Route::get('/languages', [TerminologyController::class, 'languages'])->name('languages');
        Route::get('/glossary', [TerminologyController::class, 'glossary'])->name('glossary');
        Route::post('/memory', [TerminologyController::class, 'memory'])->name('memory');

        Route::middleware('can:'.TranslationPermission::ManageGlossary->value)->group(function (): void {
            Route::post('/glossary', [TerminologyController::class, 'store'])->name('store');
            Route::patch('/glossary/{entry}', [TerminologyController::class, 'update'])->whereNumber('entry')->name('update');
            Route::delete('/glossary/{entry}', [TerminologyController::class, 'destroy'])->whereNumber('entry')->name('destroy');
        });
    });
