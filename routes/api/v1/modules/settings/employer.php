<?php

use App\Http\Controllers\Recruitment\Employer\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [WorkspaceController::class, 'settings'])->middleware('can:settings.own')->name('settings.show');

Route::patch('/settings', [WorkspaceController::class, 'updateSettings'])->middleware('can:settings.own')->name('settings.update');
