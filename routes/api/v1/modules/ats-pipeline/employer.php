<?php

use App\Http\Controllers\AtsPipeline\Employer\PipelineController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.inbox')->group(function () {
    Route::patch('/applications/{application}/stage', [PipelineController::class, 'move'])->where(RouteId::constraints('application'))->name('applications.move');
    Route::get('/pipeline', [PipelineController::class, 'pipeline'])->name('pipeline');
    Route::get('/pipeline/stages', [PipelineController::class, 'stages'])->name('pipeline.stages');
    Route::put('/pipeline/stages', [PipelineController::class, 'updateStages'])->name('pipeline.stages.update');
});
