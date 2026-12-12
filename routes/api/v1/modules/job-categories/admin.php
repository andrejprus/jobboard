<?php

use App\Http\Controllers\JobCategories\Admin\OccupationLinksController;
use App\Http\Controllers\JobCategories\Admin\OccupationMergeController;
use App\Http\Controllers\JobCategories\Admin\OccupationSynonymController;
use App\Http\Controllers\JobCategories\Admin\ProfessionSuggestionController;
use App\Http\Controllers\JobCategories\Admin\ReferenceController;
use App\Http\Controllers\JobCategories\Admin\TaxonomyController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.references')->group(function () {
    Route::prefix('taxonomy/entries/{entry}/aliases')->where(RouteId::constraints('entry'))->group(function () {
        Route::get('/', [OccupationSynonymController::class, 'index'])->name('taxonomy.aliases.index');
        Route::post('/', [OccupationSynonymController::class, 'save'])->name('taxonomy.aliases.store');
        Route::patch('/{synonym}', [OccupationSynonymController::class, 'save'])->where(RouteId::constraints('synonym'))->name('taxonomy.aliases.update');
    });
    Route::get('taxonomy/entries/{entry}/merge', [OccupationMergeController::class, 'preview'])->where(RouteId::constraints('entry'))->name('taxonomy.merge.preview');
    Route::post('taxonomy/entries/{entry}/merge', [OccupationMergeController::class, 'apply'])->where(RouteId::constraints('entry'))->name('taxonomy.merge.apply');
    Route::get('taxonomy/entries/{entry}', [TaxonomyController::class, 'context'])->where(RouteId::constraints('entry'))->name('taxonomy.context');
    Route::get('taxonomy/release', [TaxonomyController::class, 'release'])->name('taxonomy.release');
    Route::post('taxonomy/import', [TaxonomyController::class, 'import'])->name('taxonomy.import');
    Route::get('taxonomy/export', [TaxonomyController::class, 'export'])->name('taxonomy.export');
    Route::get('taxonomy/quality', [TaxonomyController::class, 'quality'])->name('taxonomy.quality');
    Route::get('taxonomy/tree', [TaxonomyController::class, 'tree'])->name('taxonomy.tree');
    Route::get('profession-suggestions', [ProfessionSuggestionController::class, 'index'])->name('profession-suggestions.index');
    Route::patch('profession-suggestions/{suggestion}', [ProfessionSuggestionController::class, 'update'])
        ->where(RouteId::constraints('suggestion'))->name('profession-suggestions.update');
    Route::prefix('/references/professions/{profession}/links')->where(RouteId::constraints('profession'))->group(function () {
        Route::get('/{linkKind}', [OccupationLinksController::class, 'show'])->name('references.professions.links.show');
        Route::patch('/{linkKind}', [OccupationLinksController::class, 'update'])->name('references.professions.links.update');
    });
    Route::get('/references', [ReferenceController::class, 'kinds'])->name('references.kinds');
    Route::get('/references/{kind}', [ReferenceController::class, 'index'])->name('references.index');
    Route::post('/references/{kind}', [ReferenceController::class, 'store'])->name('references.store');
    Route::patch('/references/{kind}/{entry}', [ReferenceController::class, 'update'])->where(RouteId::constraints('entry'))->name('references.update');
});
