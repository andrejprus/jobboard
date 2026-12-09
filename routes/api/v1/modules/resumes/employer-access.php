<?php

use App\Http\Controllers\Resumes\Candidate\ResumeGrantController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/employer')->middleware('role:employer')->group(function () {
    Route::get('candidates/{candidate}/resumes', [ResumeGrantController::class, 'employerIndex'])
        ->where(RouteId::constraints('candidate'))->name('audience.employer.candidate-resumes');
    Route::get('resume-grants/{grant}/download', [ResumeGrantController::class, 'employerDownload'])
        ->where(RouteId::constraints('grant'))->name('audience.employer.resume-grants.download');
});
