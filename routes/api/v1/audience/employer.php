<?php

use App\Http\Controllers\Api\CandidateController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\V1\Admin\VerificationDocumentController;
use App\Http\Controllers\Api\V1\Employer\ActivityController;
use App\Http\Controllers\Api\V1\Employer\AnalyticsController;
use App\Http\Controllers\Api\V1\Employer\InterviewController;
use App\Http\Controllers\Api\V1\Employer\OfferController;
use App\Http\Controllers\Api\V1\Employer\PipelineController;
use App\Http\Controllers\Api\V1\Employer\ScorecardController;
use App\Http\Controllers\Api\V1\Employer\TalentPoolController;
use App\Http\Controllers\Api\V1\Employer\TaskController;
use App\Http\Controllers\Api\V1\Employer\TeamController;
use App\Http\Controllers\Api\V1\Employer\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/companies', [WorkspaceController::class, 'companies'])->name('companies');
Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
Route::get('/company', [WorkspaceController::class, 'company'])->name('company.show');
Route::patch('/company', [WorkspaceController::class, 'updateCompany'])->middleware('can:company.manage')->name('company.update');
Route::get('/settings', [WorkspaceController::class, 'settings'])->middleware('can:settings.own')->name('settings.show');
Route::patch('/settings', [WorkspaceController::class, 'updateSettings'])->middleware('can:settings.own')->name('settings.update');

Route::get('/companies/{company}/verification-documents', [VerificationDocumentController::class, 'companyIndex'])->whereNumber('company')->name('companies.documents.index');
Route::post('/companies/{company}/verification-documents', [VerificationDocumentController::class, 'companyStore'])->whereNumber('company')->name('companies.documents.store');

Route::get('/team/eligible', [TeamController::class, 'eligible'])->name('team.eligible');
Route::get('/team', [TeamController::class, 'index'])->name('team.index');
Route::post('/team', [TeamController::class, 'store'])->name('team.store');
Route::patch('/team/{member}', [TeamController::class, 'update'])->whereNumber('member')->name('team.update');

Route::get('/jobs', [JobController::class, 'employerIndex'])->name('jobs.index');
Route::post('/jobs', [JobController::class, 'store'])->middleware('can:jobs.manage')->name('jobs.store');
Route::get('/jobs/{id}', [JobController::class, 'employerShow'])->whereNumber('id')->name('jobs.show');
Route::patch('/jobs/{id}', [JobController::class, 'update'])->middleware('can:jobs.manage')->whereNumber('id')->name('jobs.update');
Route::post('/jobs/{id}/actions', [JobController::class, 'action'])->middleware('can:jobs.manage')->whereNumber('id')->name('jobs.action');
Route::get('/jobs/{job}/recruitment', [WorkspaceController::class, 'jobDetails'])->whereNumber('job')->name('jobs.recruitment.show');
Route::patch('/jobs/{job}/recruitment', [WorkspaceController::class, 'updateJobDetails'])->whereNumber('job')->name('jobs.recruitment.update');

Route::middleware('can:candidates.search')->group(function () {
    Route::get('/candidate-search', [CandidateController::class, 'index'])->name('candidate-search');
    Route::get('/jobs/{id}/matches', [CandidateController::class, 'match'])->whereNumber('id')->name('jobs.matches');
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show'])->whereNumber('candidate')->name('candidates.show');
    Route::post('/candidates/{candidate}/invite', [CandidateController::class, 'invite'])->whereNumber('candidate')->name('candidates.invite');
});

Route::middleware('can:applications.inbox')->group(function () {
    Route::get('/applications', [PipelineController::class, 'applications'])->name('applications.index');
    Route::get('/applications/{application}', [PipelineController::class, 'show'])->whereNumber('application')->name('applications.show');
    Route::patch('/applications/{application}/viewed', [PipelineController::class, 'viewed'])->whereNumber('application')->name('applications.viewed');
    Route::patch('/applications/{application}/stage', [PipelineController::class, 'move'])->whereNumber('application')->name('applications.move');
    Route::patch('/applications/{application}/assignment', [PipelineController::class, 'assign'])->whereNumber('application')->name('applications.assign');
    Route::post('/applications/{application}/notes', [PipelineController::class, 'note'])->whereNumber('application')->name('applications.notes.store');
    Route::prefix('/applications/{application}/offers')->whereNumber('application')->name('applications.offers.')->group(function () {
        Route::get('/', [OfferController::class, 'index'])->name('index');
        Route::post('/', [OfferController::class, 'store'])->name('store');
        Route::patch('/{offer}', [OfferController::class, 'update'])->whereNumber('offer')->name('update');
        Route::post('/{offer}/actions', [OfferController::class, 'action'])->whereNumber('offer')->name('action');
    });
    Route::get('/pipeline', [PipelineController::class, 'pipeline'])->name('pipeline');
    Route::get('/pipeline/stages', [PipelineController::class, 'stages'])->name('pipeline.stages');
    Route::put('/pipeline/stages', [PipelineController::class, 'updateStages'])->name('pipeline.stages.update');
    Route::get('/interviews', [InterviewController::class, 'index'])->name('interviews.index');
    Route::post('/interviews', [InterviewController::class, 'store'])->name('interviews.store');
    Route::patch('/interviews/{interview}', [InterviewController::class, 'update'])->whereNumber('interview')->name('interviews.update');
});

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
Route::get('/reports', [AnalyticsController::class, 'report'])->name('reports');
Route::get('/notifications', [ActivityController::class, 'index'])->name('notifications');
Route::patch('/notifications/{notification}/read', [ActivityController::class, 'read'])->where('notification', '(application|event|task)-[0-9]+')->name('notifications.read');
Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
Route::patch('/tasks/{task}', [TaskController::class, 'update'])->whereNumber('task')->name('tasks.update');

Route::get('/talent-pool', [TalentPoolController::class, 'lists'])->name('talent-pool.index');
Route::post('/talent-pool', [TalentPoolController::class, 'createList'])->name('talent-pool.store');
Route::get('/talent-pool/{list}', [TalentPoolController::class, 'entries'])->whereNumber('list')->name('talent-pool.entries');
Route::put('/talent-pool/{list}/applications/{application}', [TalentPoolController::class, 'saveEntry'])
    ->whereNumber(['list', 'application'])->name('talent-pool.entries.save');
Route::delete('/talent-pool/{list}/applications/{application}', [TalentPoolController::class, 'removeEntry'])
    ->whereNumber(['list', 'application'])->name('talent-pool.entries.delete');

Route::get('/scorecards/templates', [ScorecardController::class, 'templates'])->name('scorecards.templates');
Route::post('/scorecards/templates', [ScorecardController::class, 'createTemplate'])->name('scorecards.templates.store');
Route::get('/scorecards/compare', [ScorecardController::class, 'compare'])->name('scorecards.compare');
Route::get('/applications/{application}/scorecards', [ScorecardController::class, 'index'])->whereNumber('application')->name('scorecards.index');
Route::put('/applications/{application}/scorecards', [ScorecardController::class, 'save'])->whereNumber('application')->name('scorecards.save');
