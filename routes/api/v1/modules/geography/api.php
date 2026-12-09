<?php

use App\Http\Controllers\Geography\GeographyController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::controller(GeographyController::class)->middleware('throttle:120,1')->group(function () {
    Route::get('countries', 'countries')->name('countries');
    Route::get('countries/{country}', 'country')->where('country', '[A-Za-z]{2}|[0-9]+')->name('country');
    Route::get('countries/{country}/regions', 'regions')->where('country', '[A-Za-z]{2}|[0-9]+')->name('regions');
    Route::get('countries/{country}/cities', 'countryCities')->where('country', '[A-Za-z]{2}|[0-9]+')->name('country-cities');
    Route::get('regions/{region}', 'region')->where(RouteId::constraints('region'))->name('region');
    Route::get('regions/{region}/cities', 'regionCities')->where(RouteId::constraints('region'))->name('region-cities');
    Route::get('cities/{city}', 'city')->where(RouteId::constraints('city'))->name('city');
    Route::get('locations/search', 'search')->name('search');
});
