<?php

use App\Http\Controllers\Jobs\Employer\JobFormController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('job-form')->name('job-form.')->middleware('can:jobs.manage')->group(function () {
    Route::get('/options', [JobFormController::class, 'options'])->name('options');
    Route::post('/departments', [JobFormController::class, 'createDepartment'])->name('departments.store');
    Route::get('/drafts', [JobFormController::class, 'index'])->name('drafts.index');
    Route::post('/drafts', [JobFormController::class, 'store'])->name('drafts.store');
    Route::get('/drafts/{draft}', [JobFormController::class, 'show'])->where(RouteId::constraints('draft'))->name('drafts.show');
    Route::patch('/drafts/{draft}', [JobFormController::class, 'update'])->where(RouteId::constraints('draft'))->name('drafts.update');
    Route::delete('/drafts/{draft}', [JobFormController::class, 'destroy'])->where(RouteId::constraints('draft'))->name('drafts.destroy');
    Route::post('/drafts/{draft}/publish', [JobFormController::class, 'publish'])->where(RouteId::constraints('draft'))->name('drafts.publish');
    Route::get('/jobs/{job}', [JobFormController::class, 'hydrate'])->where(RouteId::constraints('job'))->name('jobs.hydrate');
    Route::post('/jobs/{job}/duplicate', [JobFormController::class, 'duplicate'])->where(RouteId::constraints('job'))->name('jobs.duplicate');
});
