<?php

use App\Http\Controllers\Companies\Admin\CompanyController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.companies')->group(function () {
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->where(RouteId::constraints('company'))->name('companies.show');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->where(RouteId::constraints('company'))->name('companies.update');
});
