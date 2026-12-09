<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitApplicationRequest;
use App\Http\Resources\ApplicationSummaryResource;
use App\Mail\JobAppliedMail;
use App\Models\Candidate\ResumeVersion;
use App\Models\JobListing;
use App\Support\Companies\CompanyAccess;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApplicationController extends Controller
{
    public function employerIndex(Request $request): JsonResponse
    {
        $params = $request->validate(['company_id' => 'sometimes|integer|min:1']);
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $params['company_id'] ?? null);

        if (! $company || ! CompanyAccess::hasAbility($user, $company, CompanyAccess::APPLICATIONS_VIEW)) {
            return response()->json(['message' => 'User does not have a company profile.'], 403);
        }

        $jobs = $company->jobs()
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->with(['applications' => fn ($q) => $q->with('user:id,name')->latest()->orderByDesc('id')])
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->map(fn (JobListing $job) => [
                ...$job->only(['id', 'title', 'slug', 'status', 'moderation_status', 'company_id', 'created_at']),
                'applications' => ApplicationSummaryResource::collection($job->applications),
            ]);

        return response()->json($jobs);
    }

    public function seekerIndex(Request $request): JsonResponse
    {
        $applications = $request->user()->applications()
            ->with(['job.company'])
            ->latest()
            ->orderByDesc('id')
            ->get();

        return response()->json(ApplicationSummaryResource::collection($applications));
    }

    public function store(SubmitApplicationRequest $request, string $id): JsonResponse
    {
        $job = JobListing::with(['company.user', 'jobFormDetails'])->approved()->findOrFail($id);
        $user = $request->user();
        $form = $job->jobFormDetails?->publicProjection() ?? [];
        $options = $form['application'] ?? [];
        $deadline = $form['conditions']['application_deadline'] ?? null;

        if (! $job->isAvailable() || ($deadline && Carbon::parse($deadline)->endOfDay()->isPast())) {
            return response()->json(['message' => 'This job is no longer accepting applications.'], 422);
        }
        if (($options['method'] ?? 'internal') === 'external') {
            return response()->json(['message' => 'This vacancy accepts applications on the employer’s website.'], 422);
        }

        if ($user->applications()->where('job_id', $job->id)->exists()) {
            return $this->duplicate();
        }

        $errors = [];
        if (($options['resume_required'] ?? true) && ! $request->hasFile('resume') && ! $request->filled('resume_version_id')) {
            $errors['resume'] = 'Choose a resume file or a saved version.';
        }
        if (($options['cover_letter_required'] ?? false) && ! $request->filled('cover_letter')) {
            $errors['cover_letter'] = 'Enter a cover letter.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $questions = $job->screening_questions ?? [];
        if ($questions !== [] && ! hash_equals($job->screeningKey(), $request->validated('screening_key') ?? '')) {
            throw ValidationException::withMessages(['screening_answers' => 'Some vacancy questions changed. Reload the vacancy before applying.']);
        }
        $screening = ScreeningQuestions::validateAnswers($questions, $request->validated('screening_answers') ?? []);

        $version = $request->filled('resume_version_id') ? ResumeVersion::query()
            ->whereHas('resume', fn ($resume) => $resume->where('user_id', $user->id))
            ->findOrFail($request->validated('resume_version_id')) : null;
        $uploadedResume = $request->file('resume');
        $path = $version?->path ?? '';
        if ($uploadedResume) {
            $path = $request->routeIs('audience.candidate.apply')
                ? $uploadedResume->storeAs('resumes', Str::uuid().'.'.strtolower($uploadedResume->getClientOriginalExtension()), 'local')
                : $uploadedResume->store('resumes', 'local');
        }
        abort_unless(is_string($path), 503, 'Unable to store the resume.');

        try {
            $application = $user->applications()->create([
                'job_id' => $job->id,
                'resume_path' => $path,
                'resume_version_id' => $version?->id,
                'cover_letter' => $request->validated('cover_letter'),
                'screening_answers' => $screening,
                'status' => 'pending',
            ]);
        } catch (Throwable $exception) {
            if ($uploadedResume) {
                Storage::disk('local')->delete($path);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                return $this->duplicate();
            }

            throw $exception;
        }

        $employer = $job->company->user;
        if ($employer?->email && ! $employer->isBlocked() && ($employer->settings?->data['notify_new_applications'] ?? true)) {
            try {
                Mail::to($employer->email)->send(new JobAppliedMail($application));
            } catch (Throwable $e) {
                Log::error('Failed to send job application email: '.$e->getMessage());
            }
        }

        return response()->json([
            'message' => 'Application submitted successfully!',
            'application' => new ApplicationSummaryResource($application),
        ], 201);
    }

    private function duplicate(): JsonResponse
    {
        return response()->json(['message' => 'You have already applied for this job.'], 409);
    }
}
