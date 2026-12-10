<?php

use App\Http\Controllers\JobOffers\Candidate\OfferController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.own')->group(function () {
    Route::get('/offers', [OfferController::class, 'summaries'])->name('offers.index');
    Route::get('/applications/{application}/offers', [OfferController::class, 'index'])
        ->where(RouteId::constraints('application'))->name('applications.offers.index');
    Route::post('/applications/{application}/offers/{offer}/response', [OfferController::class, 'respond'])
        ->where(RouteId::constraints('application', 'offer'))->name('applications.offers.respond');
});
