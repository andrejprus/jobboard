<?php

use App\Http\Controllers\SystemHealth\Admin\MonitoringController;
use Illuminate\Support\Facades\Route;

Route::get('/security', [MonitoringController::class, 'security'])->middleware('can:admin.security')->name('security.index');
