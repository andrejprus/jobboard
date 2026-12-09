<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::get('/jobs', [DiscoveryController::class, 'jobs'])->name('jobs');
