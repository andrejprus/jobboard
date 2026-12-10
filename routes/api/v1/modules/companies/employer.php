<?php

use App\Http\Controllers\Companies\Employer\CompanyMediaController;
use App\Services\Companies\CompanyMedia;
use App\Http\Controllers\Recruitment\Employer\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/companies', [WorkspaceController::class, 'companies'])->name('companies');

Route::get('/company', [WorkspaceController::class, 'company'])->name('company.show');

Route::patch('/company', [WorkspaceController::class, 'updateCompany'])->middleware('can:company.manage')->name('company.update');

Route::post('/company/media', [CompanyMediaController::class, 'store'])->name('company.media.store');
Route::delete('/company/media/{file}', [CompanyMediaController::class, 'destroy'])
    ->where('file', CompanyMedia::FILE_PATTERN)->name('company.media.destroy');
