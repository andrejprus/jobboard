<?php

use App\Http\Controllers\Users\Candidate\AccountDataController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:settings.own')->group(function () {
    Route::get('/privacy/requests', [AccountDataController::class, 'requests'])->name('privacy.requests.index');
    Route::post('/privacy/requests', [AccountDataController::class, 'create'])->name('privacy.requests.store');
    Route::get('/privacy/requests/{id}/export', [AccountDataController::class, 'export'])->where(RouteId::constraints('id'))->name('privacy.requests.export');
});
