<?php

use App\Http\Controllers\Api\ApplicationResumeController;
use App\Http\Controllers\Api\V1\Admin\ApplicationController;
use App\Http\Controllers\Api\V1\Admin\AuditController;
use App\Http\Controllers\Api\V1\Admin\CandidateController;
use App\Http\Controllers\Api\V1\Admin\CompanyController;
use App\Http\Controllers\Api\V1\Admin\ContentController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\JobController;
use App\Http\Controllers\Api\V1\Admin\LanguageController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\Admin\MonitoringController;
use App\Http\Controllers\Api\V1\Admin\ReferenceController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\VerificationDocumentController;
use App\Support\Admin\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', DashboardController::class)->middleware('can:admin.overview')->name('dashboard');
Route::get('/dashboard-filters', [DashboardController::class, 'filters'])->middleware('can:admin.overview')->name('dashboard.filters');
Route::get('/users', [UserController::class, 'index'])->middleware('can:admin.users')->name('users.index');
Route::post('/users/export', [UserController::class, 'export'])->middleware('can:admin.users.export')->name('users.export');
Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->middleware('can:admin.users')->name('users.show');
Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->middleware('can:admin.users')->name('users.update');
Route::patch('/privacy-requests/{privacyRequest}', [UserController::class, 'resolvePrivacy'])
    ->whereNumber('privacyRequest')->middleware('can:admin.users.export')->name('privacy-requests.update');

Route::middleware('can:admin.candidates')->group(function () {
    Route::get('/candidates', [CandidateController::class, 'index'])->name('candidates.index');
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show'])->whereNumber('candidate')->name('candidates.show');
    Route::patch('/candidates/{candidate}', [CandidateController::class, 'update'])->whereNumber('candidate')->name('candidates.update');
});
Route::post('/candidates/{candidate}/contacts', [CandidateController::class, 'contacts'])
    ->whereNumber('candidate')->middleware('can:admin.pii')->name('candidates.contacts');

Route::middleware('can:admin.companies')->group(function () {
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->whereNumber('company')->name('companies.show');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->whereNumber('company')->name('companies.update');
    Route::post('/companies/{company}/verification-documents/{document}', [VerificationDocumentController::class, 'download'])
        ->whereNumber(['company', 'document'])->name('companies.verification-documents.download');
});

Route::middleware('can:admin.jobs')->group(function () {
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->whereNumber('job')->name('jobs.show');
    Route::patch('/jobs/{job}', [JobController::class, 'update'])->whereNumber('job')->name('jobs.update');
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
});
Route::post('/applications/{application}/resume', [ApplicationResumeController::class, 'adminDownload'])
    ->whereNumber('application')->middleware('can:admin.pii')->name('applications.resume');

Route::middleware('can:admin.moderation')->group(function () {
    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::get('/moderation/{report}', [ModerationController::class, 'show'])->whereNumber('report')->name('moderation.show');
    Route::patch('/moderation/{report}', [ModerationController::class, 'update'])->whereNumber('report')->name('moderation.update');
    Route::post('/moderation/{report}/message', [ModerationController::class, 'reviewMessage'])
        ->whereNumber('report')->middleware('can:admin.messages.review')->name('moderation.message');
    Route::get('/content', [ContentController::class, 'index'])->name('content.index');
    Route::put('/content/{slug}/{locale}', [ContentController::class, 'update'])->where(['slug' => '[a-z0-9][a-z0-9-]{0,79}', 'locale' => ManagedLanguage::CODE])->name('content.update');
});

Route::prefix('geography')->name('geography.')->middleware('can:admin.references')->group(function () {
    require base_path('routes/api/v1/geography.php');
    Route::get('export', [\App\Http\Controllers\Api\V1\Admin\GeographyAdminController::class, 'export'])
        ->middleware('throttle:4,1')->name('export');
    Route::post('{kind}', [\App\Http\Controllers\Api\V1\Admin\GeographyAdminController::class, 'write'])
        ->whereIn('kind', ['countries', 'regions', 'cities'])->middleware('throttle:25,1')->name('store');
    Route::patch('{kind}/{entry}', [\App\Http\Controllers\Api\V1\Admin\GeographyAdminController::class, 'write'])
        ->whereIn('kind', ['countries', 'regions', 'cities'])->whereNumber('entry')->middleware('throttle:25,1')->name('update');
});

Route::middleware('can:admin.references')->group(function () {
    Route::get('/references', [ReferenceController::class, 'kinds'])->name('references.kinds');
    Route::get('/references/{kind}', [ReferenceController::class, 'index'])->name('references.index');
    Route::post('/references/{kind}', [ReferenceController::class, 'store'])->name('references.store');
    Route::patch('/references/{kind}/{entry}', [ReferenceController::class, 'update'])->whereNumber('entry')->name('references.update');
});

Route::middleware('can:admin.languages')->group(function () {
    Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
    Route::put('/languages/{locale}', [LanguageController::class, 'update'])->where('locale', ManagedLanguage::CODE)->name('languages.update');
    Route::get('/translations/{locale}', [LanguageController::class, 'show'])->where('locale', ManagedLanguage::CODE)->name('translations.show');
    Route::put('/translations/{locale}', [LanguageController::class, 'import'])->where('locale', ManagedLanguage::CODE)->name('translations.import');
});

Route::get('/monitoring', [MonitoringController::class, 'show'])->middleware('can:admin.technical')->name('monitoring');
Route::get('/backup', [MonitoringController::class, 'backup'])->middleware('can:admin.technical')->name('backup');
Route::get('/security', [MonitoringController::class, 'security'])->middleware('can:admin.security')->name('security.index');
Route::get('/audit-log', [AuditController::class, 'index'])->middleware('can:admin.audit')->name('audit-log.index');
Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:admin.settings')->name('settings.show');
Route::patch('/settings', [SettingsController::class, 'update'])->middleware('can:admin.settings')->name('settings.update');
