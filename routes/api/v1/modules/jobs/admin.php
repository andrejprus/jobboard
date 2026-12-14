<?php

use App\Http\Controllers\Jobs\Admin\JobController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.jobs')->group(function () {
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/form-options', [JobController::class, 'options'])->middleware('can:admin.users.roles')->name('jobs.form-options');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->where(RouteId::constraints('job'))->name('jobs.show');
    Route::patch('/jobs/{job}', [JobController::class, 'update'])->where(RouteId::constraints('job'))->name('jobs.update');
    Route::middleware('can:admin.users.roles')->group(function () {
        Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
        Route::put('/jobs/{job}', [JobController::class, 'replace'])->where(RouteId::constraints('job'))->name('jobs.replace');
        Route::delete('/jobs/{job}', [JobController::class, 'destroy'])->where(RouteId::constraints('job'))->name('jobs.destroy');
    });
});
