<?php

use App\Http\Controllers\Jobs\JobController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/jobs', [JobController::class, 'employerIndex'])->name('jobs.index');

Route::post('/jobs', [JobController::class, 'store'])->middleware('can:jobs.manage')->name('jobs.store');

Route::post('/jobs/bulk-actions', [JobController::class, 'bulkAction'])->name('jobs.bulk-actions');

Route::get('/jobs/{id}', [JobController::class, 'employerShow'])->where(RouteId::constraints('id'))->name('jobs.show');

Route::patch('/jobs/{id}', [JobController::class, 'update'])->middleware('can:jobs.manage')->where(RouteId::constraints('id'))->name('jobs.update');

Route::post('/jobs/{id}/actions', [JobController::class, 'action'])->middleware('can:jobs.manage')->where(RouteId::constraints('id'))->name('jobs.action');
