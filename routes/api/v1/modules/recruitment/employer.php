<?php

use App\Http\Controllers\Recruitment\Employer\ScorecardController;
use App\Http\Controllers\Recruitment\Employer\WorkspaceController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');

Route::get('/jobs/{job}/recruitment', [WorkspaceController::class, 'jobDetails'])->where(RouteId::constraints('job'))->name('jobs.recruitment.show');

Route::patch('/jobs/{job}/recruitment', [WorkspaceController::class, 'updateJobDetails'])->where(RouteId::constraints('job'))->name('jobs.recruitment.update');

Route::get('/scorecards/templates', [ScorecardController::class, 'templates'])->name('scorecards.templates');

Route::post('/scorecards/templates', [ScorecardController::class, 'createTemplate'])->name('scorecards.templates.store');

Route::get('/scorecards/compare', [ScorecardController::class, 'compare'])->name('scorecards.compare');

Route::get('/applications/{application}/scorecards', [ScorecardController::class, 'index'])->where(RouteId::constraints('application'))->name('scorecards.index');

Route::put('/applications/{application}/scorecards', [ScorecardController::class, 'save'])->where(RouteId::constraints('application'))->name('scorecards.save');
