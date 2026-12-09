<?php

use App\Http\Controllers\SystemHealth\Admin\MonitoringController;
use Illuminate\Support\Facades\Route;

Route::get('/monitoring', [MonitoringController::class, 'show'])->middleware('can:admin.technical')->name('monitoring');

Route::get('/backup', [MonitoringController::class, 'backup'])->middleware('can:admin.technical')->name('backup');
