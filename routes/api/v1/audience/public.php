<?php

use App\Http\Controllers\Api\CandidateController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\JobTypeController;
use App\Http\Controllers\Api\PlatformPublicSettingsController;
use App\Http\Controllers\Api\V1\Admin\ContentController;
use App\Http\Controllers\Api\V1\Admin\LanguageController;
use App\Http\Controllers\Api\V1\Admin\ReferenceController;
use App\Http\Controllers\Api\V1\Candidate\ProfileAssetController;
use App\Support\Admin\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
Route::get('jobs/{slug}', [JobController::class, 'publicShow'])->name('jobs.show');
Route::get('companies', [CompanyController::class, 'publicIndex'])->name('companies.index');
Route::get('companies/{slug}', [CompanyController::class, 'publicShow'])->name('companies.show');
Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('job-types', [JobTypeController::class, 'index'])->name('job-types.index');
Route::get('candidates/{candidate}', [CandidateController::class, 'publicShow'])->whereNumber('candidate')->name('candidates.show');
Route::get('candidates/{candidate}/avatar', [ProfileAssetController::class, 'publicAvatar'])->whereNumber('candidate')->name('candidate-avatar');
Route::get('candidates/{candidate}/portfolio/{id}/assets/{asset}', [ProfileAssetController::class, 'publicPortfolio'])
    ->whereNumber(['candidate', 'id'])->whereUuid('asset')->name('candidate-portfolio.asset');

Route::get('references/{kind}', [ReferenceController::class, 'publicIndex'])->name('references.index');
Route::get('languages', [LanguageController::class, 'publicLanguages'])->name('languages.index');
Route::get('translations/{locale}', [LanguageController::class, 'publicTranslations'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
Route::get('content/{slug}', [ContentController::class, 'publicShow'])->name('content.show');

Route::get('settings', PlatformPublicSettingsController::class)->name('settings');
