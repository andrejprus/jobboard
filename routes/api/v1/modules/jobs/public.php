<?php

use App\Http\Controllers\Jobs\JobController;
use Illuminate\Support\Facades\Route;

Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');

Route::get('jobs/{slug}', [JobController::class, 'publicShow'])->name('jobs.show');
