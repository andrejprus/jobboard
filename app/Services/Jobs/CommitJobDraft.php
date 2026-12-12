<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobFormIntent;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Users\User;
use App\Rules\Jobs\JobFormValidation;
use App\Services\Audit\AuditLogger;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Notifications\RecruitmentActivity;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\Jobs\ScreeningQuestions;
use App\Support\SalaryAmounts;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final readonly class CommitJobDraft
{
    public function __construct(private AuditLogger $audit) {}

    public function commit(Company $company, User $actor, int $id, int $revision, JobFormIntent $intent): array
    {
        $publish = $intent === JobFormIntent::Publish;

        return DB::transaction(function () use ($company, $actor, $id, $revision, $publish): array {
            $actor = $actor->fresh();
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            abort_unless($actor && CompanyAccess::hasAbility($actor, $company, CompanyAccess::JOBS_MANAGE), 403);
            $drafts = new JobDrafts($company, $actor);
            $draft = $drafts->find($id, lock: true);
            ApiProblem::when((int) $draft->revision !== $revision, 409, 'jobboard_messages.draft_edit_conflict');
            if (JobDraftStatus::from($draft->status) === JobDraftStatus::Published) {
                return JobDrafts::record($draft);
            }

            $job = $draft->job_id === null ? null : $drafts->editableJob($draft->job_id, lock: true);
            if ($job === null) {
                Gate::forUser($actor)->authorize('create', [JobListing::class, $company]);
                ApiProblem::unless($publish, 422, 'jobboard_validation.job_publish_new');
            } else {
                ApiProblem::unless(hash_equals($draft->source_fingerprint, JobDrafts::fingerprint($job)), 409, 'jobboard_messages.draft_job_conflict');
            }

            if ($publish || $job?->isAvailable()) {
                JobPublication::assertAllowed($company, $job?->id);
            }

            $now = now();
            ['form' => $data, 'countryName' => $countryName] = JobFormValidation::publication(JobDrafts::data($draft), $company, $actor, $job, $publish, $now);
            $new = $job === null;
            $job ??= $company->jobs()->make([
                'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(10)),
                'status' => JobStatus::Closed, 'is_draft' => true,
            ]);
            $existingDetails = $new ? [] : JobFormDetails::forJob($job)->data ?? [];
            $copySource = $new && $draft->copied_from_id !== null
                ? $company->jobs()->with('jobFormDetails')->find($draft->copied_from_id)
                : null;
            $legacy = $copySource ?? $job;
            $previousSalary = ($copySource?->jobFormDetails->data ?? $existingDetails)['salary'] ?? [];
            $fields = $this->projection($data, $countryName);
            if ((bool) ($data['salary']['visible'] ?? true)
                && ! isset($data['salary']['min']) && ! isset($data['salary']['max'])
                && ! isset($previousSalary['min']) && ! isset($previousSalary['max'])) {
                $fields['salary_range'] = $legacy->salary_range;
                $fields['currency'] = $legacy->currency;
            }
            if ($existingDetails === [] && empty($data['location']['country'])
                && empty($data['location']['city_name']) && $data['work_format'] === JobWorkMode::Remote->referenceCode() && $legacy->country === null
                && $legacy->city === null && $legacy->exists && $legacy->location !== '') {
                $fields['location'] = $legacy->location;
            }
            if (! $new && $fields['expires_at'] !== null && $job->expires_at?->isSameDay($fields['expires_at'])) {
                $fields['expires_at'] = $job->expires_at;
            }
            $job->fill($fields);
            if ($publish) {
                $job->fill([
                    'status' => JobStatus::Active, 'published_at' => $job->published_at ?? $now,
                    'is_draft' => false, 'closed_at' => null, 'paused_at' => null,
                ]);
            }
            $changes = $job->getDirty();
            $job->save();
            $skills = array_values(array_unique(array_merge($data['required_skill_ids'] ?? [], $data['preferred_skill_ids'] ?? [])));
            $job->skills()->sync($skills);
            JobFormDetails::query()->updateOrCreate(['job_id' => $job->id], ['data' => Arr::except($data, 'company_office_id')]);
            $this->updateRecruitment($company, $job, JobPriority::from($data['priority']), (int) $data['openings'], isset($data['recruiter_id']) ? (int) $data['recruiter_id'] : null);

            $this->audit->record($new ? 'job.created' : 'job.updated', $job, [
                'draft_id' => $draft->id,
                'copied_from' => $draft->copied_from_id,
                'fields' => array_values(array_unique(array_merge(
                    array_keys($changes),
                    array_keys(array_filter($data, fn ($key) => ($existingDetails[$key] ?? null) !== $data[$key], ARRAY_FILTER_USE_KEY)),
                ))),
                'published' => $publish,
            ]);

            $committed = $drafts->query()->where(['id' => $id, 'status' => JobDraftStatus::Draft, 'revision' => $revision])->update([
                'status' => JobDraftStatus::Published->value,
                'published_job_id' => $job->id,
                'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            ApiProblem::unless($committed === 1, 409, 'jobboard_messages.draft_publish_conflict');
            RecruitmentActivity::record($company->id, $actor->id, $publish ? 'job.publish' : 'job.updated', 'job', $job->id);

            return JobDrafts::record($drafts->find($id));
        }, attempts: 5);
    }

    private function projection(array $data, ?string $country): array
    {
        $location = $data['location'] ?? [];
        $city = $location['city_name'] ?? null;
        $place = array_filter([$city, $country]);
        $salary = $data['salary'] ?? [];
        $publishedSalary = ! empty($salary['visible']) && (isset($salary['min']) || isset($salary['max']));
        $format = $data['work_format'];
        $firstLanguage = collect($data['languages'] ?? [])->first(fn ($language) => ($language['required'] ?? true));
        $deadline = $data['conditions']['application_deadline'] ?? null;
        $legacyExpiry = $deadline !== null && ApplicationDeadline::isDateOnly($deadline) ? $deadline : null;
        $expires = array_key_exists('expires_on', $data) ? $data['expires_on'] : $legacyExpiry;
        $salaryPeriod = isset($salary['period']) ? SalaryPeriod::from($salary['period']) : null;

        return [
            'title' => $data['title'],
            'description' => trim(RichTextDocument::plain($data['description'])),
            'company_office_id' => $data['company_office_id'] ?? null,
            'category_id' => $data['category_id'], 'job_type_id' => $data['job_type_id'],
            'location' => $place === [] ? __('runtime.jobs.remote_location', locale: 'en') : implode(', ', $place),
            'country' => $country, 'city' => $city,
            'salary_range' => $publishedSalary ? SalaryAmounts::jobLabel($salary, 'en') : null,
            'currency' => $publishedSalary ? $salary['currency'] : null,
            'expires_at' => $expires === null ? null : ApplicationDeadline::endOfDay($expires),
            'screening_questions' => ScreeningQuestions::publicDefinition($data['screening_questions'] ?? []),
            'matching_requirements' => array_filter([
                'minimum_experience_years' => $data['experience_min'] ?? null,
                'work_format' => $format,
                'education_level' => $data['education_level'] ?? null,
                'language' => $firstLanguage['language'] ?? null,
                'language_level' => $firstLanguage['level'] ?? null,
                'maximum_salary' => $salary['max'] ?? null,
                'salary_currency' => $salary['currency'] ?? null,
                'salary_period' => $salaryPeriod?->matchingUnit()->value,
            ], fn ($value) => $value !== null),
        ];
    }

    private function updateRecruitment(Company $company, JobListing $job, JobPriority $priority, int $openings, ?int $recruiter): void
    {
        RecruitmentJobDetail::query()->upsert([[
            'company_id' => $company->id, 'job_id' => $job->id,
            'assigned_to' => $recruiter, 'priority' => $priority->value, 'openings' => $openings,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);

        if ($recruiter !== null) {
            $member = CompanyMember::query()->where(['company_id' => $company->id, 'user_id' => $recruiter, 'active' => true])->first();
            if ($member !== null) {
                $member->jobs()->syncWithoutDetaching([$job->id]);
            }
        }
    }
}
