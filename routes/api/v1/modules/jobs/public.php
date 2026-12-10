<?php

use App\Http\Controllers\Jobs\JobController;
use App\Http\Controllers\Jobs\PublicHomeController;
use Illuminate\Support\Facades\Route;

Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
Route::get('home', PublicHomeController::class)->name('home.show');

Route::get('jobs/{slug}/similar', [JobController::class, 'similar'])->name('jobs.similar');
Route::get('jobs/{slug}', [JobController::class, 'publicShow'])->name('jobs.show');
