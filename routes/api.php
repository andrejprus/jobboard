<?php

use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\ApplicationResumeController;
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
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Controllers\Api\V1\Candidate\ProfileAssetController;
use App\Http\Controllers\Api\V1\Candidate\ResumeGrantController;
use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1')->name('geography.')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(base_path('routes/api/v1/geography.php'));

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
    Route::get('/conversations/{conversation}', [ChatController::class, 'show']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'sendMessage']);

    // Skills and the signed-in user's profile
    Route::get('/skills', [SkillController::class, 'index']);
    Route::post('/skills', [SkillController::class, 'store'])->middleware('can:admin.references');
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

    foreach (['candidate', 'employer'] as $audience) {
        Route::prefix("v1/{$audience}")->name("audience.{$audience}.")->middleware(["role:{$audience}", 'can:messages.own'])
            ->group(function () use ($audience) {
                Route::get('messages', [ChatController::class, 'index'])->name('messages.index');
                Route::get('messages/{conversation}', [ChatController::class, 'show'])->whereNumber('conversation')->name('messages.show');
                Route::post('messages/{conversation}', [ChatController::class, 'sendMessage'])->whereNumber('conversation')->name('messages.send');
                require base_path('routes/api/v1/audience/chat.php');
                if ($audience === 'employer') {
                    Route::post('messages', [ChatController::class, 'store'])->name('messages.start');
                }
            });
    }
    Route::prefix('v1/candidate')->middleware('role:candidate')->group(function () {
        Route::post('reports', [ModerationController::class, 'file'])->middleware('throttle:10,1')->name('audience.candidate.reports');
        Route::post('jobs/{id}/apply', [ApplicationController::class, 'store'])->name('audience.candidate.apply');
        Route::get('applications/{application}/resume', [ApplicationResumeController::class, 'candidateDownload'])->name('audience.candidate.application-resume');
    });
    Route::prefix('v1/employer')->middleware('role:employer')->group(function () {
        Route::post('reports', [ModerationController::class, 'file'])->middleware('throttle:10,1')->name('audience.employer.reports');
        Route::get('applications/{application}/resume', [ApplicationResumeController::class, 'employerDownload'])->name('audience.employer.application-resume');
        Route::get('candidates/{candidate}/resumes', [ResumeGrantController::class, 'employerIndex'])
            ->whereNumber('candidate')->name('audience.employer.candidate-resumes');
        Route::get('candidates/{candidate}/avatar', [ProfileAssetController::class, 'employerAvatar'])
            ->whereNumber('candidate')->name('audience.employer.candidate-avatar');
        Route::get('candidates/{candidate}/portfolio/{id}/assets/{asset}', [ProfileAssetController::class, 'employerPortfolio'])
            ->whereNumber(['candidate', 'id'])->whereUuid('asset')->name('audience.employer.candidate-portfolio.asset');
        Route::get('resume-grants/{grant}/download', [ResumeGrantController::class, 'employerDownload'])
            ->whereNumber('grant')->name('audience.employer.resume-grants.download');
    });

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
