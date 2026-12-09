<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/saved-searches', [DiscoveryController::class, 'searches'])->name('saved-searches.index');

Route::post('/saved-searches', [DiscoveryController::class, 'saveSearch'])->name('saved-searches.store');

Route::delete('/saved-searches/{id}', [DiscoveryController::class, 'removeSearch'])->where(RouteId::constraints('id'))->name('saved-searches.delete');
