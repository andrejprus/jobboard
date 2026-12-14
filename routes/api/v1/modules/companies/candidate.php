<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use App\Http\Controllers\Companies\Candidate\CompanySearchController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/companies', [DiscoveryController::class, 'companies'])->name('companies.index');

Route::get('/company-searches', [CompanySearchController::class, 'index'])->name('company-searches.index');
Route::post('/company-searches', [CompanySearchController::class, 'store'])->name('company-searches.store');
Route::patch('/company-searches/{id}', [CompanySearchController::class, 'renameSearch'])->where(RouteId::constraints('id'))->name('company-searches.rename');
Route::delete('/company-searches/{id}', [CompanySearchController::class, 'destroy'])
    ->where(RouteId::constraints('id'))->name('company-searches.delete');
