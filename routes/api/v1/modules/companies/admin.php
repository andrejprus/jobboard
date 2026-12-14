<?php

use App\Http\Controllers\Companies\Admin\CompanyController;
use App\Http\Controllers\Companies\Admin\CompanyDocumentsController;
use App\Http\Controllers\Companies\Admin\CompanyQualityController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.companies')->group(function () {
    Route::get('/companies/quality', CompanyQualityController::class)->middleware('throttle:6,1')->name('companies.quality');
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->where(RouteId::constraints('company'))->name('companies.show');
    Route::patch('/companies/{company}', [CompanyController::class, 'update'])->where(RouteId::constraints('company'))->name('companies.update');
    Route::middleware('can:admin.users.roles')->group(function () {
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::put('/companies/{company}', [CompanyController::class, 'replace'])->where(RouteId::constraints('company'))->name('companies.replace');
        Route::delete('/companies/{company}/review', [CompanyController::class, 'destroyReview'])->where(RouteId::constraints('company'))->name('companies.review.destroy');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->where(RouteId::constraints('company'))->name('companies.destroy');
    });
});

Route::post('companies/{company}/documents/{document}', [CompanyDocumentsController::class, 'download'])
    ->middleware(['can:admin.companies', 'can:admin.pii'])->whereNumber('company')
    ->whereNumber('document')->scopeBindings()->name('company-documents.download');
