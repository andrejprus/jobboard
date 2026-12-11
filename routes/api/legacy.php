<?php

use App\Http\Controllers\Applications\ApplicationController;
use App\Http\Controllers\CandidateProfiles\ProfileController;
use App\Http\Controllers\Candidates\CandidateController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Identity\AuthController;
use App\Http\Controllers\JobCategories\CategoryController;
use App\Http\Controllers\JobCategories\JobTypeController;
use App\Http\Controllers\Jobs\JobController;
use App\Http\Controllers\Messaging\ChatController;
use App\Http\Controllers\Notifications\ResumeAlertController;
use App\Http\Controllers\Skills\SkillController;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->name('legacy.auth.register');
Route::post('/login', [AuthController::class, 'login'])->name('legacy.auth.login');

Route::get('/jobs', [JobController::class, 'index'])->name('legacy.jobs.index');
Route::get('/jobs/{slug}', [JobController::class, 'show'])->name('legacy.jobs.show');
Route::get('/companies', [CompanyController::class, 'index'])->name('legacy.companies.index');
Route::get('/companies/{slug}', [CompanyController::class, 'show'])->name('legacy.companies.show');
Route::get('/categories', [CategoryController::class, 'index'])->name('legacy.categories.index');
Route::get('/job-types', [JobTypeController::class, 'index'])->name('legacy.job-types.index');

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, RequireApiAbility::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('legacy.auth.logout');
    Route::get('/user', [AuthController::class, 'user'])->name('legacy.auth.user');

    // Live chat (participants only; only employers start a conversation)
    Route::get('/conversations', [ChatController::class, 'index'])->name('legacy.conversations.index');
    Route::post('/conversations', [ChatController::class, 'store'])->middleware('role:employer')->name('legacy.conversations.store');
    Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->where(RouteId::constraints('conversation'))->name('legacy.conversations.show');
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])->where(RouteId::constraints('conversation'))->name('legacy.conversations.messages.store');

    // Skills and the signed-in user's profile
    Route::get('/skills', [SkillController::class, 'index'])->name('legacy.skills.index');
    Route::post('/skills', [SkillController::class, 'store'])->middleware('can:admin.references')->name('legacy.skills.store');
    Route::post('/profile/skills', [ProfileController::class, 'updateSkills'])->name('legacy.profile.skills.update');

    // Employer routes
    Route::middleware('role:employer')->group(function () {
        Route::post('/companies', [CompanyController::class, 'store'])->name('legacy.companies.store');
        Route::put('/companies/{id}', [CompanyController::class, 'update'])->where(RouteId::constraints('id'))->name('legacy.companies.update');
        Route::post('/jobs', [JobController::class, 'store'])->name('legacy.jobs.store');
        Route::put('/jobs/{id}', [JobController::class, 'update'])->where(RouteId::constraints('id'))->name('legacy.jobs.update');
        Route::delete('/jobs/{id}', [JobController::class, 'destroy'])->where(RouteId::constraints('id'))->name('legacy.jobs.destroy');
        Route::get('/employer/applications', [ApplicationController::class, 'employerIndex'])->name('legacy.employer.applications.index');

        // Candidate search, matching and resume alerts
        Route::get('/candidates', [CandidateController::class, 'index'])->name('legacy.candidates.index');
        Route::get('/jobs/{id}/matches', [CandidateController::class, 'match'])->where(RouteId::constraints('id'))->name('legacy.jobs.matches');
        Route::get('/alerts', [ResumeAlertController::class, 'index'])->name('legacy.alerts.index');
        Route::post('/alerts', [ResumeAlertController::class, 'store'])->name('legacy.alerts.store');
        Route::delete('/alerts/{resumeAlert}', [ResumeAlertController::class, 'destroy'])->where(RouteId::constraints('resumeAlert'))->name('legacy.alerts.destroy');
    });

    // Seeker routes
    Route::middleware('role:seeker')->group(function () {
        Route::post('/jobs/{id}/apply', [ApplicationController::class, 'store'])->where(RouteId::constraints('id'))->name('legacy.applications.store');
        Route::get('/seeker/applications', [ApplicationController::class, 'seekerIndex'])->name('legacy.seeker.applications.index');
    });
});
