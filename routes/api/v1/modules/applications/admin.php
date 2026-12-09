<?php

use App\Http\Controllers\Applications\Admin\ApplicationController;
use App\Http\Controllers\Applications\ApplicationResumeController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.jobs')->group(function () {
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
});

Route::post('/applications/{application}/resume', [ApplicationResumeController::class, 'adminDownload'])
    ->where(RouteId::constraints('application'))->middleware('can:admin.pii')->name('applications.resume');
