<?php

use App\Http\Controllers\Companies\Employer\CompanyDocumentsController;
use App\Http\Controllers\Companies\Employer\CompanyMediaController;
use App\Http\Controllers\Recruitment\Employer\WorkspaceController;
use App\Services\Companies\CompanyMedia;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/companies', [WorkspaceController::class, 'companies'])->name('companies');

Route::get('/company', [WorkspaceController::class, 'company'])->name('company.show');

Route::patch('/company', [WorkspaceController::class, 'updateCompany'])->middleware('can:company.manage')->name('company.update');

Route::post('/company/media', [CompanyMediaController::class, 'store'])->name('company.media.store');
Route::patch('/company/media/{file}', [CompanyMediaController::class, 'update'])
    ->where('file', CompanyMedia::FILE_PATTERN)->name('company.media.update');
Route::delete('/company/media/{file}', [CompanyMediaController::class, 'destroy'])
    ->where('file', CompanyMedia::FILE_PATTERN)->name('company.media.destroy');

Route::get('/company/documents', [CompanyDocumentsController::class, 'index'])->name('company.documents.index');
Route::post('/company/documents', [CompanyDocumentsController::class, 'store'])->name('company.documents.store');
Route::patch('/company/documents/{document}', [CompanyDocumentsController::class, 'update'])
    ->whereNumber('document')->name('company.documents.update');
Route::delete('/company/documents/{document}', [CompanyDocumentsController::class, 'destroy'])
    ->whereNumber('document')->name('company.documents.destroy');
Route::get('/company/documents/{document}/download', [CompanyDocumentsController::class, 'download'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('web')
    ->whereNumber('document')->name('company.documents.download');
