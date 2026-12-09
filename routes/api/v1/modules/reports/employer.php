<?php

use App\Http\Controllers\Analytics\Employer\AnalyticsController;
use Illuminate\Support\Facades\Route;

Route::get('/reports', [AnalyticsController::class, 'report'])->name('reports');
