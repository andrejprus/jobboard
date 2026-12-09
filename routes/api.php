<?php

use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CandidateController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\JobTypeController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ResumeAlertController;
use App\Http\Controllers\Api\SkillController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/jobs', [JobController::class, 'index']);
Route::get('/jobs/{slug}', [JobController::class, 'show']);
Route::get('/companies', [CompanyController::class, 'index']);
Route::get('/companies/{slug}', [CompanyController::class, 'show']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/job-types', [JobTypeController::class, 'index']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Live chat (participants only; only employers start a conversation)
    Route::get('/conversations', [ChatController::class, 'index']);
    Route::post('/conversations', [ChatController::class, 'store'])->middleware('role:employer');
    Route::get('/conversations/{conversation}', [ChatController::class, 'show']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);

    // Skills and the signed-in user's profile
    Route::get('/skills', [SkillController::class, 'index']);
    Route::post('/skills', [SkillController::class, 'store']);
    Route::post('/profile/skills', [ProfileController::class, 'updateSkills']);

    // Employer routes
    Route::middleware('role:employer')->group(function () {
        Route::post('/companies', [CompanyController::class, 'store']);
        Route::put('/companies/{id}', [CompanyController::class, 'update']);
        Route::post('/jobs', [JobController::class, 'store']);
        Route::put('/jobs/{id}', [JobController::class, 'update']);
        Route::delete('/jobs/{id}', [JobController::class, 'destroy']);
        Route::get('/employer/applications', [ApplicationController::class, 'employerIndex']);

        // Candidate search, matching and resume alerts
        Route::get('/candidates', [CandidateController::class, 'index']);
        Route::get('/jobs/{id}/matches', [CandidateController::class, 'match']);
        Route::get('/alerts', [ResumeAlertController::class, 'index']);
        Route::post('/alerts', [ResumeAlertController::class, 'store']);
        Route::delete('/alerts/{resumeAlert}', [ResumeAlertController::class, 'destroy']);
    });

    // Seeker routes
    Route::middleware('role:seeker')->group(function () {
        Route::post('/jobs/{id}/apply', [ApplicationController::class, 'store']);
        Route::get('/seeker/applications', [ApplicationController::class, 'seekerIndex']);
    });
});
