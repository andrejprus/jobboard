<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/saved-searches', [DiscoveryController::class, 'searches'])->name('saved-searches.index');
Route::get('/saved-matches', [DiscoveryController::class, 'savedMatches'])->name('saved-matches.index');

Route::post('/saved-searches', [DiscoveryController::class, 'saveSearch'])->name('saved-searches.store');

Route::put('/saved-searches/{id}', [DiscoveryController::class, 'updateSearch'])->where(RouteId::constraints('id'))->name('saved-searches.update');
Route::patch('/saved-searches/{id}', [DiscoveryController::class, 'renameSearch'])->where(RouteId::constraints('id'))->name('saved-searches.rename');
Route::delete('/saved-searches/{id}', [DiscoveryController::class, 'removeSearch'])->where(RouteId::constraints('id'))->name('saved-searches.delete');
