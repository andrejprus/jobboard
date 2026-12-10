<?php

use App\Http\Controllers\Candidates\Candidate\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', DashboardController::class)->name('dashboard');
Route::get('/statistics', [DashboardController::class, 'statistics'])->name('statistics');
