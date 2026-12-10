<?php

use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\Public\CompanyMediaController;
use App\Services\Companies\CompanyMedia;
use Illuminate\Support\Facades\Route;

Route::get('companies', [CompanyController::class, 'publicIndex'])->name('companies.index');

Route::get('companies/{slug}', [CompanyController::class, 'publicShow'])->name('companies.show');

Route::get('company-media/{company}/{file}', CompanyMediaController::class)
    ->whereNumber('company')->where('file', CompanyMedia::FILE_PATTERN)->name('company-media.show');
