<?php

use App\Http\Controllers\Api\V1\Candidate\ResumeController;
use Illuminate\Support\Facades\Route;

Route::get('/resumes/{id}/versions/{version}/pdf', [ResumeController::class, 'exportPdf'])
    ->middleware('can:resumes.own')->whereNumber(['id', 'version'])->name('resumes.versions.pdf');
