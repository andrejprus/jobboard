<?php

namespace App\Queries\Jobs;

use App\Models\Companies\Company;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Rules\Jobs\JobFormValidation;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\JobDrafts;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class JobFormQuery
{
    public function __construct(private ReferenceCatalog $catalog) {}

    public function options(Company $company, User $actor, string $locale, int $page, ?int $department, ?int $recruiter): array
    {
        $reference = [];
        foreach ([
            'categories', 'subcategories', 'employment_types', 'work_formats', 'countries',
            'currencies', 'languages', 'language_levels', 'education_levels', 'contract_types', 'experience_levels', 'benefits',
        ] as $kind) {
            $reference[$kind] = $this->catalog->entries($kind)->get()->map(static function (object $entry) use ($kind, $locale): array {
                $code = in_array($kind, ['countries', 'currencies'], true) ? strtoupper($entry->code) : $entry->code;

                return [
                    'id' => $entry->id, 'registry_id' => $entry->registry_id,
                    'parent_id' => $entry->parent_id, 'code' => $code,
                    'name' => ReferenceCatalog::label($entry, $locale, config('app.fallback_locale')),
                ];
            });
        }

        $reference += ['regions' => [], 'cities' => []];

        $departmentOptions = DB::table('job_form_departments')->where('company_id', $company->id)->select('id', 'name');
        $recruiterOptions = CompanyAccess::eligibleStaff($company, null, CompanyAccess::APPLICATIONS_MANAGE)->toBase()->select('id', 'name');
        $departments = (clone $departmentOptions)->orderBy('name')->orderBy('id')->simplePaginate(50, page: $page);
        $recruiters = (clone $recruiterOptions)->orderBy('name')->orderBy('id')->simplePaginate(50, page: $page);

        return [
            'company' => $company->only(['id', 'name']),
            'can_create' => CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_MANAGE),
            'can_manage_departments' => CompanyAccess::hasAbility($actor, $company, CompanyAccess::COMPANY_MANAGE),
            'references' => $reference,
            'departments' => $departments->items(),
            'recruiters' => $recruiters->items(),
            'next_page' => $departments->hasMorePages() || $recruiters->hasMorePages() ? $page + 1 : null,
            'selected_department' => $department === null ? null : $departmentOptions->find($department),
            'selected_recruiter' => $recruiter === null ? null : $recruiterOptions->find($recruiter),
            'career_levels' => $reference['experience_levels']->pluck('code')->all(),
            'priorities' => JobFormValidation::PRIORITIES,
            'salary_periods' => JobFormValidation::SALARY_PERIODS,
            'salary_bases' => JobFormValidation::SALARY_BASES,
            'contact_visibilities' => JobFormValidation::CONTACT_VISIBILITIES,
            'schedule_types' => JobFormValidation::SCHEDULE_TYPES,
            'probation_limits' => JobFormValidation::PROBATION_LIMITS,
            'question_types' => ScreeningQuestions::TYPES,
        ];
    }

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function drafts(JobDrafts $drafts, int $page): LengthAwarePaginator
    {
        return $drafts->query()->where('status', 'draft')->latest('updated_at')->orderByDesc('id')->paginate(25, page: $page);
    }

    public function editing(JobDrafts $drafts, int $job): array
    {
        $vacancy = $drafts->editableJob($job);
        $existing = $drafts->query()->where(['job_id' => $job, 'status' => 'draft'])->first();
        if ($existing) {
            return JobDrafts::record($existing);
        }
        $form = JobDrafts::fromJob($vacancy);

        return [
            'id' => null, 'company_id' => $vacancy->company_id, 'job_id' => $vacancy->id, 'status' => 'editing',
            'job_status' => $vacancy->status, 'revision' => null, 'form' => $form,
        ];
    }

    public function skills(array $form): array
    {
        return Skill::query()->whereKey(array_unique(array_merge($form['required_skill_ids'] ?? [], $form['preferred_skill_ids'] ?? [])))
            ->orderBy('name')->get(['id', 'name'])->toArray();
    }
}
