<?php

use App\Http\Controllers\Resumes\Candidate\ResumeController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/resumes/{id}/versions/{version}/pdf', [ResumeController::class, 'exportPdf'])
    ->middleware('can:resumes.own')->where(RouteId::constraints('id', 'version'))->name('resumes.versions.pdf');
