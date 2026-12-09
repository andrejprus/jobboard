<?php

use App\Http\Controllers\Api\V1\Employer\JobFormController;
use Illuminate\Support\Facades\Route;

Route::prefix('job-form')->name('job-form.')->middleware('can:jobs.manage')->group(function () {
    Route::get('/options', [JobFormController::class, 'options'])->name('options');
    Route::post('/departments', [JobFormController::class, 'createDepartment'])->name('departments.store');
    Route::get('/drafts', [JobFormController::class, 'index'])->name('drafts.index');
    Route::post('/drafts', [JobFormController::class, 'store'])->name('drafts.store');
    Route::get('/drafts/{draft}', [JobFormController::class, 'show'])->whereNumber('draft')->name('drafts.show');
    Route::patch('/drafts/{draft}', [JobFormController::class, 'update'])->whereNumber('draft')->name('drafts.update');
    Route::delete('/drafts/{draft}', [JobFormController::class, 'destroy'])->whereNumber('draft')->name('drafts.destroy');
    Route::post('/drafts/{draft}/publish', [JobFormController::class, 'publish'])->whereNumber('draft')->name('drafts.publish');
    Route::get('/jobs/{job}', [JobFormController::class, 'hydrate'])->whereNumber('job')->name('jobs.hydrate');
    Route::post('/jobs/{job}/duplicate', [JobFormController::class, 'duplicate'])->whereNumber('job')->name('jobs.duplicate');
});
