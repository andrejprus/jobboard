<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobContactVisibility;
use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\ProbationPeriodUnit;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Enums\Jobs\ScreeningQuestionType;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobFormDraft;
use App\Models\Settings\PlatformSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\JobDrafts;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class JobFormQuery
{
    public function __construct(private ReferenceCatalog $catalog, private CompanyJobDefaults $companyDefaults) {}

    public function adminOptions(int $company, User $actor, string $locale, int $page, ?int $department, ?int $recruiter, ?int $office): array
    {
        return $this->options(Company::query()->findOrFail($company), $actor, $locale, $page, $department, $recruiter,
            compactTaxonomy: true, officePage: $page, office: $office);
    }

    public function options(Company $company, User $actor, string $locale, int $page, ?int $department, ?int $recruiter, bool $compactTaxonomy = false, ?int $officePage = null, ?int $office = null): array
    {
        $reference = [];
        foreach ([
            'categories', 'subcategories', 'employment_types', 'work_formats', 'countries',
            'currencies', 'languages', 'language_levels', 'education_levels', 'contract_types', 'experience_levels', 'benefits',
        ] as $kind) {
            if ($kind === 'subcategories' && $compactTaxonomy) {
                $reference[$kind] = collect();

                continue;
            }
            $options = [];
            foreach ($this->catalog->entries($kind)->get() as $model) {
                $entry = ReferenceCatalog::present($model, $kind);
                $code = in_array($kind, ['countries', 'currencies'], true) ? strtoupper($entry->code) : $entry->code;

                $options[] = [
                    'id' => $entry->id, 'registry_id' => $entry->registry_id,
                    'parent_id' => $entry->parent_id, 'code' => $code,
                    'name' => ReferenceCatalog::label($entry, $locale, config('app.fallback_locale')),
                ];
            }
            $reference[$kind] = collect($options);
        }

        $index = new OccupationIndex;
        foreach (['categories', 'subcategories'] as $kind) {
            $reference[$kind] = $reference[$kind]->sortBy(static fn (array $row): array => [$index->key($row['name'], $locale), $row['code']])->values();
        }
        $reference += ['regions' => collect(), 'cities' => collect()];

        $departmentOptions = JobFormDepartment::query()->where('company_id', $company->id)->select('id', 'name');
        $recruiterOptions = CompanyAccess::eligibleStaff($company, null, CompanyAccess::APPLICATIONS_MANAGE)->select('id', 'name');
        $departments = (clone $departmentOptions)->orderBy('name')->orderBy('id')->simplePaginate(50, page: $page);
        $recruiters = (clone $recruiterOptions)->orderBy('name')->orderBy('id')->simplePaginate(50, page: $page);
        $defaults = $this->companyDefaults->read($company, $reference, $officePage, $office);

        return [
            'company' => $company->only(['id', 'name']),
            ...$defaults,
            'field_actions' => PlatformSetting::get('job_field_actions'),
            'can_create' => CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_MANAGE),
            'can_manage_departments' => CompanyAccess::hasAbility($actor, $company, CompanyAccess::COMPANY_MANAGE),
            'references' => $reference,
            'departments' => $departments->items(),
            'recruiters' => $recruiters->items(),
            'next_page' => $departments->hasMorePages() || $recruiters->hasMorePages() || $defaults['more_offices'] ? $page + 1 : null,
            'selected_department' => $department === null ? null : $departmentOptions->find($department),
            'selected_recruiter' => $recruiter === null ? null : $recruiterOptions->find($recruiter),
            'career_levels' => $reference['experience_levels']->pluck('code')->all(),
            'priorities' => JobPriority::values(),
            'salary_periods' => SalaryPeriod::values(),
            'salary_bases' => SalaryTaxType::values(),
            'contact_visibilities' => JobContactVisibility::values(),
            'schedule_types' => JobScheduleType::values(),
            'probation_limits' => ProbationPeriodUnit::limits(),
            'question_types' => ScreeningQuestionType::values(),
        ];
    }

    /** @return LengthAwarePaginator<int, JobFormDraft> */
    public function drafts(JobDrafts $drafts, int $page, bool $newOnly = false, ?string $search = null): LengthAwarePaginator
    {
        $query = $drafts->query()->where('status', JobDraftStatus::Draft);
        if ($newOnly) {
            $query->whereNull('job_id');
        }
        if (filled($search)) {
            BooleanSearch::whereContains($query, 'data->title', $search);
        }

        return $query->latest('updated_at')->orderByDesc('id')->paginate(25, page: $page);
    }

    public function editing(JobDrafts $drafts, int $job): array
    {
        $vacancy = $drafts->editableJob($job);
        $existing = $drafts->query()->where(['job_id' => $job, 'status' => JobDraftStatus::Draft])->first();
        if ($existing) {
            return JobDrafts::record($existing);
        }
        $form = JobDrafts::fromJob($vacancy);

        return [
            'id' => null, 'company_id' => $vacancy->company_id, 'job_id' => $vacancy->id, 'status' => JobDraftStatus::Editing->value,
            'job_status' => $vacancy->status?->value, 'revision' => null, 'form' => $form,
        ];
    }

    public function skills(array $form): array
    {
        return Skill::query()->whereKey(array_unique(array_merge($form['required_skill_ids'] ?? [], $form['preferred_skill_ids'] ?? [])))
            ->orderBy('name')->get(['id', 'name'])->toArray();
    }
}
