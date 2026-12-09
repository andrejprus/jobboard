<?php

use App\Http\Controllers\Applications\ApplicationResumeController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/employer')->middleware('role:employer')->group(function () {
    Route::get('applications/{application}/resume', [ApplicationResumeController::class, 'employerDownload'])->where(RouteId::constraints('application'))->name('audience.employer.application-resume');
});
