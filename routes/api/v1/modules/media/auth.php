<?php

use App\Enums\Media\DocumentSubject;
use App\Http\Controllers\Media\RecruitmentDocumentController;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('recruitment-documents/{subject}/{owner}')->name('recruitment-documents.')
    ->middleware(['auth:sanctum', EnsureAccountIsActive::class, RequireApiAbility::class])
    ->where(['subject' => implode('|', array_column(DocumentSubject::cases(), 'value')), ...RouteId::constraints('owner', 'document')])
    ->group(function (): void {
        Route::get('/', [RecruitmentDocumentController::class, 'index'])->name('index');
        Route::post('/', [RecruitmentDocumentController::class, 'store'])->name('store');
        Route::patch('/{document}', [RecruitmentDocumentController::class, 'update'])->name('update');
        Route::delete('/{document}', [RecruitmentDocumentController::class, 'destroy'])->name('destroy');
        Route::get('/{document}/download', [RecruitmentDocumentController::class, 'download'])->name('download');
    });
