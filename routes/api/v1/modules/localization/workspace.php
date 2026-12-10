<?php

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Controllers\TranslationManagement\TranslationAuditController;
use App\Http\Controllers\TranslationManagement\TranslationWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('translation-workspace')->name('translation-workspace.')->group(function (): void {
    Route::middleware('can:'.TranslationPermission::View->value)->group(function (): void {
        Route::get('/', [TranslationWorkspaceController::class, 'index'])->name('index');
        Route::get('/overview', [TranslationWorkspaceController::class, 'overview'])->name('overview');
        Route::get('/audit', TranslationAuditController::class)->name('audit');
        Route::get('/history', [TranslationWorkspaceController::class, 'history'])->name('history');
        Route::get('/enums', [TranslationWorkspaceController::class, 'enumGroups'])->name('enums.index');
        Route::get('/enums/{group}', [TranslationWorkspaceController::class, 'enumGroup'])
            ->where('group', '[a-z][a-z0-9_]{0,80}')->name('enums.show');
    });
    Route::put('/drafts', [TranslationWorkspaceController::class, 'draft'])->can(TranslationPermission::Edit->value)->name('draft');
    Route::post('/import', [TranslationWorkspaceController::class, 'import'])->can(TranslationPermission::Import->value)->name('import');
    Route::post('/bulk', [TranslationWorkspaceController::class, 'bulk'])->can(TranslationPermission::View->value)->name('bulk');
    Route::get('/export', [TranslationWorkspaceController::class, 'export'])->can(TranslationPermission::Export->value)->name('export');
    Route::post('/{transition}', [TranslationWorkspaceController::class, 'transition'])
        ->whereIn('transition', array_column(TranslationTransition::cases(), 'value'))->name('transition');
});
