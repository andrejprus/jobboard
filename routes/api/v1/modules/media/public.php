<?php

use App\Http\Controllers\Media\PublicMediaImageController;
use App\Http\Controllers\Media\RecruitmentDocumentController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('media/images/{fingerprint}', PublicMediaImageController::class)
    ->where('fingerprint', '[a-f0-9]{64}')
    ->withoutMiddleware(['throttle:api-v1', EnsureFrontendRequestsAreStateful::class])
    ->middleware('throttle:public-media')->name('media.image');

Route::prefix('jobs/{owner}/documents')->name('recruitment-documents.')->where(RouteId::constraints('owner', 'document'))
    ->group(function (): void {
        Route::get('/', [RecruitmentDocumentController::class, 'publicIndex'])->name('index');
        Route::get('/{document}/download', [RecruitmentDocumentController::class, 'publicDownload'])->name('download');
    });
