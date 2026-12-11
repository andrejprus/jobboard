<?php

use App\Http\Controllers\Seo\Admin\SeoDashboardController;
use App\Http\Controllers\Seo\Admin\SeoIndexingController;
use App\Http\Controllers\Seo\Admin\SeoManagerController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('seo')->name('seo.')->middleware('can:admin.seo')->group(function () {
    $sections = ['settings', 'templates', 'metadata', 'landings', 'redirects'];

    Route::get('/dashboard', SeoDashboardController::class)->name('dashboard');
    Route::get('/indexing', [SeoIndexingController::class, 'index'])->name('indexing.index');
    Route::post('/indexing/{id}/retry', [SeoIndexingController::class, 'retry'])->where(RouteId::constraints('id'))->name('indexing.retry');
    Route::post('/indexing/process', [SeoIndexingController::class, 'process'])->middleware('throttle:6,1')->name('indexing.process');
    Route::post('/indexing/providers/refresh', [SeoIndexingController::class, 'diagnostics'])->middleware('throttle:6,1')->name('indexing.diagnostics');
    Route::post('/indexing/providers/report', [SeoIndexingController::class, 'report'])->middleware('throttle:6,1')->name('indexing.providers.report');
    Route::post('/indexing/providers/inspect', [SeoIndexingController::class, 'inspect'])->middleware('throttle:6,1')->name('indexing.providers.inspect');
    Route::post('/preview/{section}', [SeoManagerController::class, 'preview'])->whereIn('section', $sections)->name('preview');
    Route::post('/landings/{id}/{operation}', [SeoManagerController::class, 'publication'])
        ->where(RouteId::constraints('id'))->whereIn('operation', ['publish', 'unpublish'])->name('publication');
    Route::get('/{section}', [SeoManagerController::class, 'index'])->whereIn('section', [...$sections, 'revisions', 'audit'])->name('index');
    Route::post('/{section}', [SeoManagerController::class, 'store'])->whereIn('section', $sections)->name('store');
    Route::patch('/{section}/{id}', [SeoManagerController::class, 'update'])
        ->whereIn('section', $sections)->where(RouteId::constraints('id'))->name('update');
    Route::delete('/{section}/{id}', [SeoManagerController::class, 'destroy'])
        ->whereIn('section', $sections)->where(RouteId::constraints('id'))->name('destroy');
});
