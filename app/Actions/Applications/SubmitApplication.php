<?php

namespace App\Actions\Applications;

use App\Data\Applications\ApplicationSubmission;
use App\Data\Applications\ApplicationSubmissionFailure;
use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Applications\ApplicationDocuments;
use App\Services\Applications\ApplicationWriteRequests;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SubmitApplication
{
    public function __construct(
        private SendApplicationEmail $email,
        private ApplicationWriteRequests $writeRequests,
    ) {}

    public function handle(User $user, string $id, ApplicationSubmission $data, ?string $idempotencyKey = null): Application|ApplicationSubmissionFailure
    {
        $keyHash = $idempotencyKey === null ? null : hash('sha256', $idempotencyKey);
        $uploadFingerprint = $keyHash !== null && $data->upload !== null ? ApplicationDocuments::fingerprint($data->upload) : null;
        $stagedPath = null;
        if ($data->upload !== null) {
            // Both the actor and the opening are rechecked with the write lock below.
            abort_if($user->isBlocked() || ! $user->isSeeker(), 403);
            abort_unless(JobListing::query()->approved()->whereKey($id)->exists(), 404);
            $stagedPath = ApplicationDocuments::store($data->upload['path'], $data->upload['name']);
        }

        try {
            $result = $this->persist($user, $id, $data, $keyHash, $uploadFingerprint, $stagedPath);
            if ($stagedPath !== null && $result instanceof Application && $result->resume_path === $stagedPath) {
                if (DB::transactionLevel() > 0) {
                    $savedPath = $stagedPath;
                    DB::afterRollBack(static fn () => ApplicationDocuments::delete($savedPath));
                }
                $stagedPath = null;
            }

            return $result;
        } finally {
            if ($stagedPath !== null) {
                ApplicationDocuments::delete($stagedPath);
            }
        }
    }

    private function persist(
        User $user,
        string $id,
        ApplicationSubmission $data,
        ?string $keyHash,
        ?string $uploadFingerprint,
        ?string $stagedPath,
    ): Application|ApplicationSubmissionFailure {

        try {
            return DB::transaction(function () use ($user, $id, $data, $keyHash, $uploadFingerprint, $stagedPath) {
                [$candidate, $job] = $this->lockScope($user, $id);
                $options = $job->jobFormDetails?->data['application'] ?? [];

                $unavailable = $this->unavailable($job, $options);
                if ($unavailable !== null && $keyHash === null) {
                    return $unavailable;
                }
                $existing = $candidate->applications()->where('job_id', $job->id)->first();
                if ($existing !== null && $keyHash !== null && $this->writeRequests->matches($existing, $keyHash, $data, $uploadFingerprint)) {
                    return $this->withSubmissionRelations($existing, $candidate, $job);
                }
                if ($unavailable !== null) {
                    return $unavailable;
                }
                if ($existing !== null) {
                    return ApplicationSubmissionFailure::Duplicate;
                }

                $this->assertRequirements($job, $options, $data);
                $questions = $job->screening_questions ?? [];
                $screening = ScreeningQuestions::validateAnswers($questions, $data->screeningAnswers);
                $version = $this->resolveResumeVersion($candidate, $data);

                $application = $candidate->applications()->create([
                    'job_id' => $job->id, 'resume_path' => $stagedPath ?? $version?->path ?? '', 'resume_version_id' => $version?->id,
                    'cover_letter' => $data->coverLetter, 'cover_letter_document' => $data->coverLetterDocument,
                    'screening_answers' => $screening, 'status' => ApplicationStatus::Pending,
                ]);
                if ($keyHash !== null) {
                    $this->writeRequests->record($application, $keyHash, $data->fingerprint($screening, $uploadFingerprint), $questions);
                }

                $job->load('company.user');
                $employer = $job->company->user;
                if ($employer?->email && ! $employer->isBlocked() && ($employer->settings?->data['notify_new_applications'] ?? true)) {
                    DB::afterCommit(fn () => $this->email->handle($application, $employer->email));
                }

                return $keyHash === null ? $application : $this->withSubmissionRelations($application, $candidate, $job);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $failure) {
            if ($keyHash === null) {
                return ApplicationSubmissionFailure::Duplicate;
            }

            return DB::transaction(function () use ($user, $id, $data, $keyHash, $uploadFingerprint, $failure) {
                [$candidate, $job] = $this->lockScope($user, $id);
                $existing = $candidate->applications()->where('job_id', $job->id)->first();
                if ($existing === null) {
                    throw $failure;
                }

                return $this->writeRequests->matches($existing, $keyHash, $data, $uploadFingerprint)
                    ? $this->withSubmissionRelations($existing, $candidate, $job)
                    : ($this->unavailable($job, $job->jobFormDetails?->data['application'] ?? []) ?? ApplicationSubmissionFailure::Duplicate);
            }, attempts: 3);
        }
    }

    /** @return array{User, JobListing} */
    private function lockScope(User $user, string $id): array
    {
        $candidate = User::query()->lockForUpdate()->findOrFail($user->id);
        abort_if($candidate->isBlocked() || ! $candidate->isSeeker(), 403);

        return [$candidate, JobListing::with('jobFormDetails')->approved()->withDiscoverableEmployer()->lockForUpdate()->findOrFail($id)];
    }

    private function unavailable(JobListing $job, array $options): ?ApplicationSubmissionFailure
    {
        return match (true) {
            ! $job->acceptsApplications($job->jobFormDetails?->data['conditions']['application_deadline'] ?? null) => ApplicationSubmissionFailure::Closed,
            ($options['method'] ?? 'internal') === 'external' => ApplicationSubmissionFailure::External,
            default => null,
        };
    }

    private function withSubmissionRelations(Application $application, User $candidate, JobListing $job): Application
    {
        return $application->setRelation('job', $job->loadMissing('company'))->setRelation('user', $candidate);
    }

    private function resolveResumeVersion(User $candidate, ApplicationSubmission $data): ?ResumeVersion
    {
        if ($data->resumeId === null && $data->resumeVersionId === null) {
            return null;
        }

        return ResumeVersion::query()->whereHas('resume', fn ($resume) => $resume->where('user_id', $candidate->id))
            ->when($data->resumeId !== null, fn ($versions) => $versions->where('resume_id', $data->resumeId))
            ->when($data->resumeVersionId !== null, fn ($versions) => $versions->whereKey($data->resumeVersionId))
            ->orderByDesc('version')->lockForUpdate()->firstOrFail();
    }

    private function assertRequirements(JobListing $job, array $options, ApplicationSubmission $data): void
    {
        $errors = [];
        if (($options['resume_required'] ?? true) && $data->upload === null && $data->resumeId === null && $data->resumeVersionId === null) {
            $errors['resume'] = __('jobboard_validation.resume_required');
        }
        if ($data->upload !== null && ! ($options['resume_upload_allowed'] ?? true)) {
            $errors[$data->upload['field'] ?? 'resume'] = __('jobboard_validation.resume_upload_not_allowed');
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
