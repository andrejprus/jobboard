<?php

namespace App\Support\Jobs;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\JobFormDetails;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Companies\CompanyAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class PublishJobForm
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Company $company, User $actor, int $id, int $revision, bool $publish): array
    {
        $drafts = new JobDrafts($company, $actor);

        return DB::transaction(function () use ($company, $actor, $id, $revision, $publish, $drafts) {
            $draft = $drafts->find($id, lock: true);
            abort_if((int) $draft->revision !== $revision, 409, 'This draft changed in another editor. Reload the latest saved version.');
            if ($draft->status === 'published') {
                return JobDrafts::record($draft);
            }

            $job = $draft->job_id === null ? null : $drafts->editableJob($draft->job_id);
            if ($job === null) {
                abort_unless(CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_MANAGE), 403);
                abort_unless($publish, 422, 'Publish a new vacancy to make this draft a job listing.');
            } else {
                abort_unless(hash_equals($draft->source_fingerprint, JobDrafts::fingerprint($job)), 409, 'The vacancy changed after this draft was opened. Open a fresh draft before updating the vacancy.');
                abort_if($publish && $job->archived_at !== null, 422, 'Copy an archived vacancy to publish it again.');
            }

            if ($publish || $job?->isAvailable()) {
                $this->assertCanPublish($company, $job);
            }

            $data = JobFormValidation::publication(JobDrafts::data($draft), $company, $actor, $job, $publish || $job?->isAvailable());
            $new = $job === null;
            $job ??= $company->jobs()->make([
                'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(10)),
                'status' => 'closed', 'is_draft' => true,
            ]);
            $existingDetails = $new ? [] : JobFormDetails::forJob($job)?->data ?? [];
            $legacy = $new && $draft->copied_from_id !== null
                ? $company->jobs()->find($draft->copied_from_id)
                : $job;
            $fields = $this->projection($data);
            if ($legacy !== null && (bool) ($data['salary']['visible'] ?? true)
                && ! isset($data['salary']['min']) && ! isset($data['salary']['max'])
                && ! isset($existingDetails['salary']['min']) && ! isset($existingDetails['salary']['max'])) {
                $fields['salary_range'] = $legacy->salary_range;
                $fields['currency'] = $legacy->currency;
            }
            if ($legacy !== null && $existingDetails === [] && empty($data['location']['country'])
                && empty($data['location']['city_name']) && $data['work_format'] === 'remote' && $legacy->country === null
                && $legacy->city === null && $legacy->location !== null) {
                $fields['location'] = $legacy->location;
            }
            if (! $new && isset($data['conditions']['application_deadline'])
                && $job->expires_at?->toDateString() === $data['conditions']['application_deadline']) {
                $fields['expires_at'] = $job->expires_at;
            }
            $job->fill($fields);
            if ($publish) {
                $job->fill([
                    'status' => 'active', 'published_at' => $job->published_at ?? now(),
                    'is_draft' => false, 'closed_at' => null, 'paused_at' => null,
                ]);
            }
            $changes = $job->getDirty();
            $job->save();
            $skills = array_values(array_unique(array_merge($data['required_skill_ids'] ?? [], $data['preferred_skill_ids'] ?? [])));
            $job->skills()->sync($skills);
            JobFormDetails::query()->updateOrCreate(['job_id' => $job->id], ['data' => $data]);
            $this->updateRecruitment($company, $job, $data);

            $this->audit->record($new ? 'job.created' : 'job.updated', $job, [
                'draft_id' => $draft->id,
                'copied_from' => $draft->copied_from_id,
                'fields' => array_values(array_unique(array_merge(
                    array_keys($changes),
                    array_keys(array_filter($data, fn ($key) => ($existingDetails[$key] ?? null) !== $data[$key], ARRAY_FILTER_USE_KEY)),
                ))),
                'published' => $publish,
            ]);

            $committed = $drafts->query()->where(['id' => $id, 'status' => 'draft', 'revision' => $revision])->update([
                'status' => 'published',
                'published_job_id' => $job->id,
                'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            abort_unless($committed === 1, 409, 'This draft changed before it could be published.');

            return JobDrafts::record($drafts->find($id));
        }, attempts: 5);
    }

    private function assertCanPublish(Company $company, ?JobListing $job): void
    {
        abort_if(DB::table('company_admin_reviews')->where(['company_id' => $company->id, 'publishing_restricted' => true])->exists(), 403, 'Job publication is restricted for this company.');
        $limit = (int) PlatformSetting::get('max_active_jobs_per_employer', 0);
        abort_if($limit > 0 && $company->jobs()->available()->when($job !== null, fn ($jobs) => $jobs->whereKeyNot($job->id))
            ->count() >= $limit, 422, 'This company has reached its active job limit.');
    }

    private function projection(array $data): array
    {
        $location = $data['location'] ?? [];
        $country = isset($location['country']) ? JobFormValidation::referenceCode('countries', $location['country'])?->name : null;
        $city = ! empty($location['city_id'])
            ? DB::table('reference_entries')->where('id', $location['city_id'])->value('name')
            : ($location['city_name'] ?? null);
        $place = array_filter([$city, $country]);
        $salary = $data['salary'] ?? [];
        $publishedSalary = ! empty($salary['visible']) && (isset($salary['min']) || isset($salary['max']));
        $format = $data['work_format'] === 'onsite' ? 'onsite' : $data['work_format'];
        $firstLanguage = collect($data['languages'] ?? [])->first(fn ($language) => ($language['required'] ?? true));
        $deadline = $data['conditions']['application_deadline'] ?? null;
        $salaryPeriod = ['hourly' => 'hour', 'daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'yearly' => 'year'];

        return [
            'title' => $data['title'],
            'description' => trim(JobDescription::plain($data['description'])),
            'category_id' => $data['category_id'], 'job_type_id' => $data['job_type_id'],
            'location' => $place === [] ? Str::headline($format) : implode(', ', $place),
            'country' => $country, 'city' => $city,
            'salary_range' => $publishedSalary ? self::salaryText($salary) : null,
            'currency' => $publishedSalary ? $salary['currency'] : null,
            'expires_at' => $deadline === null ? null : Carbon::parse($deadline)->endOfDay(),
            'screening_questions' => ScreeningQuestions::publicDefinition($data['screening_questions'] ?? []),
            'matching_requirements' => array_filter([
                'minimum_experience_years' => $data['experience_min'] ?? null,
                'work_format' => $format,
                'education_level' => $data['education_level'] ?? null,
                'language' => $firstLanguage['language'] ?? null,
                'language_level' => $firstLanguage['level'] ?? null,
                'maximum_salary' => $salary['max'] ?? null,
                'salary_currency' => $salary['currency'] ?? null,
                'salary_period' => $salaryPeriod[$salary['period'] ?? ''] ?? null,
            ], fn ($value) => $value !== null),
        ];
    }

    private static function salaryText(array $salary): string
    {
        $amount = match (true) {
            isset($salary['min'], $salary['max']) => $salary['min'].'–'.$salary['max'],
            isset($salary['min']) => 'From '.$salary['min'],
            default => 'Up to '.$salary['max'],
        };

        return $amount.' '.$salary['currency'].' / '.$salary['period'];
    }

    private function updateRecruitment(Company $company, JobListing $job, array $data): void
    {
        $recruiter = $data['recruiter_id'] ?? null;
        DB::table('recruitment_job_details')->upsert([[
            'company_id' => $company->id, 'job_id' => $job->id,
            'assigned_to' => $recruiter, 'priority' => $data['priority'], 'openings' => $data['openings'],
            'created_at' => now(), 'updated_at' => now(),
        ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);

        if ($recruiter !== null) {
            $member = CompanyMember::query()->where(['company_id' => $company->id, 'user_id' => $recruiter, 'active' => true])->first();
            if ($member !== null) {
                DB::table('company_member_jobs')->insertOrIgnore(['company_member_id' => $member->id, 'job_id' => $job->id]);
            }
        }
    }
}
