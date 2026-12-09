<?php

use App\Http\Controllers\Administration\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', DashboardController::class)->middleware('can:admin.overview')->name('dashboard');

Route::get('/dashboard-filters', [DashboardController::class, 'filters'])->middleware('can:admin.overview')->name('dashboard.filters');
