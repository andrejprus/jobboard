<?php

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Controllers\TranslationManagement\DictionaryTranslationController;
use App\Services\TranslationManagement\DictionaryTranslationCatalog;
use Illuminate\Support\Facades\Route;

Route::middleware('can:'.TranslationPermission::View->value)
    ->prefix('translation-workspace/dictionaries')->name('translation-workspace.dictionaries.')
    ->group(function (): void {
        Route::get('/', [DictionaryTranslationController::class, 'options'])->name('options');
        Route::prefix('{kind}')->where(['kind' => implode('|', DictionaryTranslationCatalog::kinds())])->group(function (): void {
            Route::get('/', [DictionaryTranslationController::class, 'index'])->name('index');
            Route::prefix('{entry}/{field}')->where([
                'entry' => '[1-9][0-9]{0,17}', 'field' => implode('|', array_column(DictionaryTranslationField::cases(), 'value')),
            ])->group(function (): void {
                Route::get('/history', [DictionaryTranslationController::class, 'history'])->name('history');
                Route::put('/', [DictionaryTranslationController::class, 'draft'])->can(TranslationPermission::Edit->value)->name('draft');
                Route::post('/{transition}', [DictionaryTranslationController::class, 'transition'])
                    ->whereIn('transition', array_column(array_filter(TranslationTransition::cases(), fn ($case) => $case !== TranslationTransition::Reset), 'value'))
                    ->name('transition');
            });
        });
    });
