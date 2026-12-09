<?php

use App\Enums\BusinessModule;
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
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1')->name('geography.')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(fn () => BusinessModule::Geography->mount('api'));

Route::prefix('v1/account')->name('account.')->group(base_path('routes/api/v1/account.php'));

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/jobs', [JobController::class, 'index']);
Route::get('/jobs/{slug}', [JobController::class, 'show']);
Route::get('/companies', [CompanyController::class, 'index']);
Route::get('/companies/{slug}', [CompanyController::class, 'show']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/job-types', [JobTypeController::class, 'index']);

// Audience API (docs/cabinets/overview.md): public, then candidate/employer/admin inside the auth group below.
Route::prefix('v1/public')->name('audience.public.')->group(base_path('routes/api/v1/audience/public.php'));

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Live chat (participants only; only employers start a conversation)
    Route::get('/conversations', [ChatController::class, 'index']);
    Route::post('/conversations', [ChatController::class, 'store'])->middleware('role:employer');
    Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->where(RouteId::constraints('conversation'));
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage'])->where(RouteId::constraints('conversation'));

    // Skills and the signed-in user's profile
    Route::get('/skills', [SkillController::class, 'index']);
    Route::post('/skills', [SkillController::class, 'store'])->middleware('can:admin.references');
    Route::post('/profile/skills', [ProfileController::class, 'updateSkills']);

    // Employer routes
    Route::middleware('role:employer')->group(function () {
        Route::post('/companies', [CompanyController::class, 'store']);
        Route::put('/companies/{id}', [CompanyController::class, 'update'])->where(RouteId::constraints('id'));
        Route::post('/jobs', [JobController::class, 'store']);
        Route::put('/jobs/{id}', [JobController::class, 'update'])->where(RouteId::constraints('id'));
        Route::delete('/jobs/{id}', [JobController::class, 'destroy'])->where(RouteId::constraints('id'));
        Route::get('/employer/applications', [ApplicationController::class, 'employerIndex']);

        // Candidate search, matching and resume alerts
        Route::get('/candidates', [CandidateController::class, 'index']);
        Route::get('/jobs/{id}/matches', [CandidateController::class, 'match'])->where(RouteId::constraints('id'));
        Route::get('/alerts', [ResumeAlertController::class, 'index']);
        Route::post('/alerts', [ResumeAlertController::class, 'store']);
        Route::delete('/alerts/{resumeAlert}', [ResumeAlertController::class, 'destroy'])->where(RouteId::constraints('resumeAlert'));
    });

    // Seeker routes
    Route::middleware('role:seeker')->group(function () {
        Route::post('/jobs/{id}/apply', [ApplicationController::class, 'store'])->where(RouteId::constraints('id'));
        Route::get('/seeker/applications', [ApplicationController::class, 'seekerIndex']);
    });

    BusinessModule::Messaging->mount('authenticated');
    require base_path('routes/api/v1/audience/candidate-access.php');
    require base_path('routes/api/v1/audience/employer-access.php');

    // Audience API: one cabinet each; the route files add their own `can:` abilities.
    Route::prefix('v1/candidate')->middleware('role:candidate')->name('audience.candidate.')->group(base_path('routes/api/v1/audience/candidate.php'));
    Route::prefix('v1/candidate')->middleware('role:candidate')->name('audience.candidate.')
        ->group(base_path('routes/api/v1/audience/candidate-interviews.php'));
    Route::prefix('v1/candidate')->middleware('role:candidate')->name('audience.candidate.')
        ->group(base_path('routes/api/v1/audience/candidate-resume-extensions.php'));
    Route::prefix('v1/candidate')->middleware('role:candidate')->name('audience.candidate.')
        ->group(base_path('routes/api/v1/audience/candidate-preferences.php'));
    Route::prefix('v1/employer')->middleware('role:employer')->name('audience.employer.')->group(base_path('routes/api/v1/audience/employer.php'));
    Route::prefix('v1/employer')->middleware('role:employer')->name('audience.employer.')->group(base_path('routes/api/v1/audience/job-form.php'));
    Route::prefix('v1/admin')->middleware('role:admin')->name('audience.admin.')->group(base_path('routes/api/v1/audience/admin.php'));
});
