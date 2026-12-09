<?php

use App\Http\Controllers\Recruitment\Employer\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/companies', [WorkspaceController::class, 'companies'])->name('companies');

Route::get('/company', [WorkspaceController::class, 'company'])->name('company.show');

Route::patch('/company', [WorkspaceController::class, 'updateCompany'])->middleware('can:company.manage')->name('company.update');
