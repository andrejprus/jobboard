<?php

use App\Http\Controllers\Analytics\Employer\AnalyticsController;
use Illuminate\Support\Facades\Route;

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
