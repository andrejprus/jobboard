<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::get('/recommendations', [DiscoveryController::class, 'recommendations'])->name('recommendations.index');
