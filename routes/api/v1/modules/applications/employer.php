<?php

use App\Http\Controllers\AtsPipeline\Employer\PipelineController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.inbox')->group(function () {
    Route::get('/applications', [PipelineController::class, 'applications'])->name('applications.index');
    Route::get('/applications/{application}', [PipelineController::class, 'show'])->where(RouteId::constraints('application'))->name('applications.show');
    Route::patch('/applications/{application}/viewed', [PipelineController::class, 'viewed'])->where(RouteId::constraints('application'))->name('applications.viewed');
    Route::patch('/applications/{application}/assignment', [PipelineController::class, 'assign'])->where(RouteId::constraints('application'))->name('applications.assign');
    Route::post('/applications/{application}/notes', [PipelineController::class, 'note'])->where(RouteId::constraints('application'))->name('applications.notes.store');
});
