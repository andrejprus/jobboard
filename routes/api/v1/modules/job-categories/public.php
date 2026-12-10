<?php

use App\Http\Controllers\JobCategories\Admin\ReferenceController;
use App\Http\Controllers\JobCategories\CategoryController;
use App\Http\Controllers\JobCategories\JobTypeController;
use Illuminate\Support\Facades\Route;

Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

Route::get('job-types', [JobTypeController::class, 'index'])->name('job-types.index');

Route::get('references/{kind}', [ReferenceController::class, 'publicIndex'])->name('references.index');
