<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/favorites', [DiscoveryController::class, 'favorites'])->name('favorites.index');

Route::put('/favorites/{id}', [DiscoveryController::class, 'saveFavorite'])->where(RouteId::constraints('id'))->name('favorites.store');

Route::delete('/favorites/{id}', [DiscoveryController::class, 'removeFavorite'])->where(RouteId::constraints('id'))->name('favorites.delete');
