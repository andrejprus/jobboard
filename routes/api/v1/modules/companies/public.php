<?php

use App\Http\Controllers\Companies\CompanyController;
use Illuminate\Support\Facades\Route;

Route::get('companies', [CompanyController::class, 'publicIndex'])->name('companies.index');

Route::get('companies/{slug}', [CompanyController::class, 'publicShow'])->name('companies.show');
