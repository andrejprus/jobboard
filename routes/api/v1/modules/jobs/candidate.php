<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::get('/jobs', [DiscoveryController::class, 'jobs'])->name('jobs');
Route::get('/jobs/card-states', [DiscoveryController::class, 'cardStates'])->middleware('can:applications.own')->name('jobs.card-states');
