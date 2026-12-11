<?php

use App\Http\Controllers\JobCategories\Admin\ReferenceController;
use App\Http\Controllers\JobCategories\CategoryController;
use App\Http\Controllers\JobCategories\JobTypeController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

Route::get('job-types', [JobTypeController::class, 'index'])->name('job-types.index');

Route::get('references/{kind}', [ReferenceController::class, 'publicIndex'])->name('references.index');
Route::get('references/professions/{profession}/recommendations', [ReferenceController::class, 'recommendations'])
    ->where(RouteId::constraints('profession'))->name('references.professions.recommendations');
