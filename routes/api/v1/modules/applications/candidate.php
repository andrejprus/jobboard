<?php

use App\Http\Controllers\Applications\Candidate\ApplicationController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.own')->group(function () {
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::get('/applications/{id}', [ApplicationController::class, 'show'])->where(RouteId::constraints('id'))->name('applications.show');
    Route::patch('/applications/{id}/withdraw', [ApplicationController::class, 'withdraw'])->where(RouteId::constraints('id'))->name('applications.withdraw');
});
