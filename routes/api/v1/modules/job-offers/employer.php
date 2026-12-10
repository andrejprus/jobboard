<?php

use App\Http\Controllers\JobOffers\Employer\OfferController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.inbox')->group(function () {
    Route::get('/offers', [OfferController::class, 'company'])->name('offers.index');
    Route::prefix('/applications/{application}/offers')->where(RouteId::constraints('application'))->name('applications.offers.')->group(function () {
        Route::get('/', [OfferController::class, 'index'])->name('index');
        Route::post('/', [OfferController::class, 'store'])->name('store');
        Route::patch('/{offer}', [OfferController::class, 'update'])->where(RouteId::constraints('offer'))->name('update');
        Route::post('/{offer}/actions', [OfferController::class, 'action'])->where(RouteId::constraints('offer'))->name('action');
    });
});
