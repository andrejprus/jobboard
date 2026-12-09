<?php

use App\Http\Controllers\Verification\Admin\VerificationDocumentController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.companies')->group(function () {
    Route::post('/companies/{company}/verification-documents/{document}', [VerificationDocumentController::class, 'download'])
        ->where(RouteId::constraints('company', 'document'))->name('companies.verification-documents.download');
});
