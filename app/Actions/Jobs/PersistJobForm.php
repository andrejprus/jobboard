<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Users\User;
use App\Rules\Jobs\JobFormValidation;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\Jobs\ScreeningQuestions;
use App\Support\SalaryAmounts;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class PersistJobForm
{
    /**
     * Both editors call this inside their authorized transaction. Administrative
     * edits never publish a draft or change moderation and lifecycle states.
     *
     * @return array{JobListing, array, list<string>}
     */
    public function handle(
        Company $company,
        User $actor,
        ?JobListing $job,
        array $form,
        bool $publish = false,
        ?int $copyId = null,
        array $legacyFields = [],
    ): array {
        $now = now();
        ['form' => $data, 'countryName' => $countryName] = JobFormValidation::publication($form, $company, $actor, $job, $publish, $now);
        $new = $job === null;
        $job ??= $company->jobs()->make([
            'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(10)),
            'status' => JobStatus::Closed, 'is_draft' => true,
        ]);
        $existingDetails = $new ? [] : JobFormDetails::forJob($job)->data ?? [];
        $copySource = $new && $copyId !== null
            ? $company->jobs()->with('jobFormDetails')->find($copyId)
            : null;
        $legacy = $copySource ?? $job;
        $previousSalary = ($copySource?->jobFormDetails->data ?? $existingDetails)['salary'] ?? [];
        $fields = $this->projection($data, $countryName);
        if ((bool) ($data['salary']['visible'] ?? true)
            && ! isset($data['salary']['min']) && ! isset($data['salary']['max'])
            && (array_key_exists('salary_range', $legacyFields) || (! isset($previousSalary['min']) && ! isset($previousSalary['max'])))) {
            if (array_key_exists('salary_range', $legacyFields)) {
                $fields['salary_range'] = $legacyFields['salary_range'];
            } else {
                $fields['salary_range'] = $legacy->salary_range;
                $fields['currency'] = $legacy->currency;
            }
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

        $changed = array_values(array_unique(array_merge(
            array_keys($changes),
            array_keys(array_filter($data, fn ($key) => ($existingDetails[$key] ?? null) !== $data[$key], ARRAY_FILTER_USE_KEY)),
        )));

        return [$job, $data, $changed];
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
