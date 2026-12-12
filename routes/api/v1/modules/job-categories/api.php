<?php

use App\Http\Controllers\JobCategories\Admin\ReferenceController;
use App\Http\Controllers\JobCategories\TaxonomyController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('job-categories', [ReferenceController::class, 'publicIndex'])->defaults('kind', 'categories')->name('categories.index');
Route::get('job-categories/{category}', [TaxonomyController::class, 'category'])
    ->where(RouteId::constraints('category'))->name('categories.show');
Route::get('job-categories/{category}/children', [TaxonomyController::class, 'children'])
    ->where(RouteId::constraints('category'))->defaults('kind', 'subcategories')->name('categories.children');
Route::get('job-categories/{category}/professions', [TaxonomyController::class, 'children'])
    ->where(RouteId::constraints('category'))->defaults('kind', 'professions')->name('categories.professions');

Route::get('professions', [ReferenceController::class, 'publicIndex'])->defaults('kind', 'professions')->name('professions.index');
Route::get('professions/search', [ReferenceController::class, 'publicIndex'])->defaults('kind', 'professions')->name('professions.search');
Route::get('professions/{profession}', [TaxonomyController::class, 'profession'])
    ->where(RouteId::constraints('profession'))->name('professions.show');
Route::get('professions/{profession}/specializations', [TaxonomyController::class, 'specializations'])
    ->where(RouteId::constraints('profession'))->defaults('kind', 'positions')->name('professions.specializations');
Route::get('professions/{profession}/categories', [TaxonomyController::class, 'paths'])
    ->where(RouteId::constraints('profession'))->name('professions.categories');
foreach (['skills', 'certifications', 'related'] as $group) {
    Route::get("professions/{profession}/{$group}", [TaxonomyController::class, 'related'])
        ->where(RouteId::constraints('profession'))->defaults('group', $group)->name('professions.'.$group);
}

Route::get('skills/search', [ReferenceController::class, 'publicIndex'])->defaults('kind', 'skills')->name('skills.search');
Route::get('industries', [ReferenceController::class, 'publicIndex'])->defaults('kind', 'industries')->name('industries.index');
