<?php

use App\Http\Controllers\Resumes\Candidate\ResumeController;
use App\Http\Controllers\Resumes\Candidate\ResumeGrantController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:resumes.own')->group(function () {
    Route::get('/resumes', [ResumeController::class, 'index'])->name('resumes.index');
    Route::post('/resumes', [ResumeController::class, 'store'])->name('resumes.store');
    Route::post('/resumes/preview', [ResumeController::class, 'preview'])->middleware('throttle:10,1')->name('resumes.preview');
    Route::patch('/resumes/{id}', [ResumeController::class, 'update'])->where(RouteId::constraints('id'))->name('resumes.update');
    Route::post('/resumes/{id}/grants', [ResumeGrantController::class, 'store'])->where(RouteId::constraints('id'))->name('resumes.grants.store');
    Route::delete('/resumes/{id}/grants/{grant}', [ResumeGrantController::class, 'destroy'])
        ->where(RouteId::constraints('id', 'grant'))->name('resumes.grants.delete');
    Route::post('/resumes/{id}/copy', [ResumeController::class, 'duplicate'])->where(RouteId::constraints('id'))->name('resumes.copy');
    Route::delete('/resumes/{id}', [ResumeController::class, 'destroy'])->where(RouteId::constraints('id'))->name('resumes.delete');
    Route::post('/resumes/{id}/versions', [ResumeController::class, 'version'])->where(RouteId::constraints('id'))->name('resumes.versions.store');
    Route::get('/resumes/{id}/versions/{version}', [ResumeController::class, 'download'])
        ->where(RouteId::constraints('id', 'version'))->name('resumes.versions.download');
    Route::get('/resumes/{id}/versions/{version}/access-history', [ResumeController::class, 'accessHistory'])
        ->where(RouteId::constraints('id', 'version'))->name('resumes.versions.access-history');
});
