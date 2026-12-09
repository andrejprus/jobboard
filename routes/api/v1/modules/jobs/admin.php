<?php

use App\Http\Controllers\Jobs\Admin\JobController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.jobs')->group(function () {
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->where(RouteId::constraints('job'))->name('jobs.show');
    Route::patch('/jobs/{job}', [JobController::class, 'update'])->where(RouteId::constraints('job'))->name('jobs.update');
});
