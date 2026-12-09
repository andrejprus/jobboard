<?php

use App\Http\Controllers\Verification\Admin\VerificationDocumentController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/companies/{company}/verification-documents', [VerificationDocumentController::class, 'companyIndex'])->where(RouteId::constraints('company'))->name('companies.documents.index');

Route::post('/companies/{company}/verification-documents', [VerificationDocumentController::class, 'companyStore'])->where(RouteId::constraints('company'))->name('companies.documents.store');
