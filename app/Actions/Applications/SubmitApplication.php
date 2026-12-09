<?php

namespace App\Actions\Applications;

use App\Data\Applications\ApplicationSubmission;
use App\Data\Applications\ApplicationSubmissionFailure;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Applications\ApplicationDocuments;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SubmitApplication
{
    public function __construct(private SendApplicationEmail $email) {}

    public function handle(User $user, string $id, ApplicationSubmission $data): Application|ApplicationSubmissionFailure
    {
        try {
            return DB::transaction(function () use ($user, $id, $data) {
                $candidate = User::query()->lockForUpdate()->findOrFail($user->id);
                abort_if($candidate->isBlocked() || $candidate->account_deleted_at !== null || ! $candidate->isSeeker(), 403);

                $job = JobListing::with(['company.user', 'jobFormDetails'])->approved()->lockForUpdate()->findOrFail($id);
                $options = $job->jobFormDetails?->data['application'] ?? [];

                if (! $job->isAvailable()) {
                    return ApplicationSubmissionFailure::Closed;
                }
                if (($options['method'] ?? 'internal') === 'external') {
                    return ApplicationSubmissionFailure::External;
                }
                if ($candidate->applications()->where('job_id', $job->id)->exists()) {
                    return ApplicationSubmissionFailure::Duplicate;
                }

                $this->assertRequirements($job, $options, $data);
                $screening = ScreeningQuestions::validateAnswers($job->screening_questions ?? [], $data->screeningAnswers);
                $version = $data->resumeVersionId === null ? null : ResumeVersion::query()
                    ->whereHas('resume', fn ($resume) => $resume->where('user_id', $candidate->id))
                    ->lockForUpdate()->findOrFail($data->resumeVersionId);

                $path = $version?->path ?? '';
                if ($data->upload !== null) {
                    $path = ApplicationDocuments::store($data->upload['path'], $data->upload['name']);
                    DB::afterRollBack(static fn () => ApplicationDocuments::delete($path));
                }

                $application = $candidate->applications()->create([
                    'job_id' => $job->id, 'resume_path' => $path, 'resume_version_id' => $version?->id,
                    'cover_letter' => $data->coverLetter, 'screening_answers' => $screening, 'status' => 'pending',
                ]);

                $employer = $job->company->user;
                if ($employer?->email && ! $employer->isBlocked() && ($employer->settings?->data['notify_new_applications'] ?? true)) {
                    DB::afterCommit(fn () => $this->email->handle($application, $employer->email));
                }

                return $application;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return ApplicationSubmissionFailure::Duplicate;
        }
    }

    private function assertRequirements(JobListing $job, array $options, ApplicationSubmission $data): void
    {
        $errors = [];
        if (($options['resume_required'] ?? true) && $data->upload === null && $data->resumeVersionId === null) {
            $errors['resume'] = __('jobboard_validation.resume_required');
        }
        if (($options['cover_letter_required'] ?? false) && blank($data->coverLetter)) {
            $errors['cover_letter'] = __('jobboard_validation.cover_letter_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (($job->screening_questions ?? []) !== [] && ! hash_equals($job->screeningKey(), $data->screeningKey ?? '')) {
            throw ValidationException::withMessages(['screening_answers' => __('jobboard_validation.screening_changed')]);
        }
    }
}
