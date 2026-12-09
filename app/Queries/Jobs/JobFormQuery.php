<?php

namespace App\Queries\Jobs;

use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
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

    public function options(Company $company, User $actor, string $locale): array
    {
        $reference = [];
        foreach ([
            'categories', 'subcategories', 'employment_types', 'work_formats', 'countries',
            'currencies', 'languages', 'language_levels', 'education_levels', 'contract_types',
        ] as $kind) {
            $reference[$kind] = $this->catalog->entries($kind)->get()->map(static function (object $entry) use ($kind, $locale): array {
                $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $code = in_array($kind, ['countries', 'currencies'], true) ? strtoupper($entry->code) : $entry->code;

                return [
                    'id' => $entry->id, 'registry_id' => $entry->registry_id,
                    'parent_id' => $entry->parent_id, 'code' => $code, 'name' => $labels[$locale] ?? $entry->name,
                ];
            });
        }

        $reference += ['regions' => [], 'cities' => []];

        $members = CompanyMember::query()->where(['company_id' => $company->id, 'active' => true])->pluck('user_id');
        $recruiters = User::query()->employers()->whereNull('blocked_at')->whereIn('id', $members->push($company->user_id))
            ->orderBy('name')->get()
            ->filter(fn (User $staff) => CompanyAccess::hasAbility($staff, $company, CompanyAccess::APPLICATIONS_MANAGE))
            ->values()->map(fn (User $staff) => $staff->only(['id', 'name']));

        return [
            'company' => $company->only(['id', 'name']),
            'can_create' => CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_MANAGE),
            'can_manage_departments' => CompanyAccess::hasAbility($actor, $company, CompanyAccess::COMPANY_MANAGE),
            'references' => $reference,
            'departments' => DB::table('job_form_departments')->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'recruiters' => $recruiters,
            'career_levels' => JobFormValidation::CAREER_LEVELS,
            'priorities' => JobFormValidation::PRIORITIES,
            'salary_periods' => JobFormValidation::SALARY_PERIODS,
            'salary_bases' => JobFormValidation::SALARY_BASES,
            'contact_visibilities' => JobFormValidation::CONTACT_VISIBILITIES,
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
