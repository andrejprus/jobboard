<?php

use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\Public\CompanyDocumentsController;
use App\Http\Controllers\Companies\Public\CompanyMediaController;
use App\Services\Companies\CompanyMedia;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('companies', [CompanyController::class, 'publicIndex'])->name('companies.index');

Route::get('companies/{slug}', [CompanyController::class, 'publicShow'])->name('companies.show');

Route::get('company-media/{company}/{file}', CompanyMediaController::class)
    ->whereNumber('company')->where('file', CompanyMedia::FILE_PATTERN)
    ->withoutMiddleware('throttle:api-v1')->middleware('throttle:public-media')->name('company-media.show');

Route::get('companies/{company}/documents/{document}', [CompanyDocumentsController::class, 'download'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('web')
    ->whereNumber('document')->name('company-documents.download');
