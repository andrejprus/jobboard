<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Jobs\JobDraftRequest;
use App\Http\Requests\Jobs\PublishJobFormRequest;
use App\Models\CompanyMember;
use App\Models\Skill;
use App\Models\User;
use App\Support\Admin\ReferenceCatalog;
use App\Support\Audit\AuditLogger;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Jobs\JobDrafts;
use App\Support\Jobs\JobFormValidation;
use App\Support\Jobs\PublishJobForm;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class JobFormController
{
    public function options(Request $request, CompanyContext $context, ReferenceCatalog $catalog): JsonResponse
    {
        $company = $context->require(CompanyAccess::JOBS_MANAGE);
        $reference = [];
        foreach ([
            'categories', 'subcategories', 'employment_types', 'work_formats', 'countries',
            'currencies', 'languages', 'language_levels', 'education_levels', 'contract_types',
        ] as $kind) {
            $reference[$kind] = $catalog->entries($kind)->get()->map(static function (object $entry) use ($kind): array {
                $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $code = in_array($kind, ['countries', 'currencies'], true) ? strtoupper($entry->code) : $entry->code;

                return [
                    'id' => $entry->id, 'registry_id' => $entry->registry_id,
                    'parent_id' => $entry->parent_id, 'code' => $code, 'name' => $labels[app()->getLocale()] ?? $entry->name,
                ];
            });
        }

        $reference += ['regions' => [], 'cities' => []];

        $members = CompanyMember::query()->where(['company_id' => $company->id, 'active' => true])->pluck('user_id');
        $recruiters = User::query()->employers()->whereNull('blocked_at')->whereIn('id', $members->push($company->user_id))
            ->orderBy('name')->get()
            ->filter(fn (User $staff) => CompanyAccess::hasAbility($staff, $company, CompanyAccess::APPLICATIONS_MANAGE))
            ->values()->map(fn (User $staff) => $staff->only(['id', 'name']));

        return response()->json(['data' => [
            'company' => $company->only(['id', 'name']),
            'can_create' => CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_MANAGE),
            'can_manage_departments' => CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::COMPANY_MANAGE),
            'references' => $reference,
            'departments' => DB::table('job_form_departments')->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'recruiters' => $recruiters,
            'career_levels' => JobFormValidation::CAREER_LEVELS,
            'priorities' => JobFormValidation::PRIORITIES,
            'salary_periods' => JobFormValidation::SALARY_PERIODS,
            'salary_bases' => JobFormValidation::SALARY_BASES,
            'contact_visibilities' => JobFormValidation::CONTACT_VISIBILITIES,
            'question_types' => ScreeningQuestions::TYPES,
        ]]);
    }

    public function createDepartment(Request $request, CompanyContext $context, AuditLogger $audit): JsonResponse
    {
        $company = $context->require(CompanyAccess::COMPANY_MANAGE);
        $data = $request->validate([
            'name' => ['required', 'string', 'between:2,120', Rule::unique('job_form_departments', 'name')->where('company_id', $company->id)],
        ]);
        $department = DB::transaction(function () use ($company, $data, $audit) {
            $id = DB::table('job_form_departments')->insertGetId([
                'company_id' => $company->id, 'name' => $data['name'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $audit->record('job.department_created', $company, ['department_id' => $id]);

            return ['id' => $id, 'name' => $data['name']];
        }, attempts: 5);

        return response()->json(['data' => $department], 201);
    }

    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $rows = $drafts->query()->where('status', 'draft')->latest('updated_at')->orderByDesc('id')->paginate(25);

        return response()->json([
            'data' => $rows->getCollection()->map(fn (object $draft) => [
                'id' => $draft->id, 'company_id' => $draft->company_id, 'job_id' => $draft->job_id,
                'title' => JobDrafts::data($draft)['title'] ?? null,
                'updated_at' => $draft->updated_at, 'revision' => $draft->revision,
            ])->all(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function show(Request $request, CompanyContext $context, int $draft): JsonResponse
    {
        $draft = $this->drafts($request, $context)->find($draft);

        return $this->response($draft);
    }

    public function hydrate(Request $request, CompanyContext $context, int $job): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $vacancy = $drafts->editableJob($job);
        $existing = $drafts->query()->where(['job_id' => $job, 'status' => 'draft'])->first();
        if ($existing) {
            return $this->response($existing);
        }
        $form = JobDrafts::fromJob($vacancy);

        return response()->json(['data' => [
            'id' => null, 'company_id' => $vacancy->company_id, 'job_id' => $vacancy->id, 'status' => 'editing',
            'job_status' => $vacancy->status, 'revision' => null, 'form' => $form, 'skills' => $this->skills($form),
        ]]);
    }

    public function store(JobDraftRequest $request, CompanyContext $context, AuditLogger $audit): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $data = $request->validated();
        $job = isset($data['job_id']) ? $drafts->editableJob((int) $data['job_id']) : null;
        $form = JobFormValidation::draft($data['form']);

        [$draft, $created] = DB::transaction(function () use ($drafts, $data, $job, $form, $audit) {
            [$draft, $created] = $drafts->create($job === null ? $form : array_replace(JobDrafts::fromJob($job), $form), $job, $data['client_key'] ?? null);
            if ($created) {
                $audit->record('job.draft_created', $job, ['draft_id' => $draft->id, 'company_id' => $draft->company_id]);
            }

            return [$draft, $created];
        }, attempts: 5);

        return $this->response($draft, $created ? 201 : 200, ['reused' => ! $created]);
    }

    public function update(JobDraftRequest $request, CompanyContext $context, AuditLogger $audit, int $draft): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $data = $request->validated();
        $form = JobFormValidation::draft($data['form']);

        $record = DB::transaction(function () use ($drafts, $draft, $data, $form, $audit) {
            $current = $drafts->find($draft, lock: true);
            $record = $drafts->save($current, (int) $data['revision'], $form);
            $audit->record('job.draft_updated', meta: ['draft_id' => $record->id, 'company_id' => $record->company_id, 'revision' => $record->revision]);

            return $record;
        }, attempts: 5);

        return $this->response($record);
    }

    public function duplicate(Request $request, CompanyContext $context, AuditLogger $audit, int $job): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $vacancy = $drafts->editableJob($job);
        $form = JobDrafts::fromJob($vacancy);
        $form['title'] = Str::limit($form['title'], 143, '').' (copy)';
        $form['conditions']['application_deadline'] = null;
        $form['conditions']['starts_on'] = null;

        $record = DB::transaction(function () use ($drafts, $form, $vacancy, $audit) {
            [$record] = $drafts->create($form, copy: $vacancy);
            $audit->record('job.draft_duplicated', $vacancy, ['draft_id' => $record->id]);

            return $record;
        }, attempts: 5);

        return $this->response($record, 201);
    }

    public function publish(PublishJobFormRequest $request, CompanyContext $context, PublishJobForm $publisher, int $draft): JsonResponse
    {
        $company = $context->require(CompanyAccess::JOBS_MANAGE);
        $validated = $request->validated();
        $record = $publisher->handle(
            $company, $request->user(), $draft, (int) $validated['revision'], ($validated['intent'] ?? 'publish') === 'publish',
        );

        return response()->json(['data' => [...$record, 'skills' => $this->skills($record['form'])]]);
    }

    public function destroy(Request $request, CompanyContext $context, AuditLogger $audit, int $draft): JsonResponse
    {
        $drafts = $this->drafts($request, $context);
        $validated = $request->validate(['revision' => ['required', 'integer', 'min:1']]);

        DB::transaction(function () use ($drafts, $draft, $validated, $audit) {
            $record = $drafts->find($draft, lock: true);
            $deleted = $drafts->query()->where(['id' => $draft, 'status' => 'draft', 'revision' => $validated['revision']])->delete();
            abort_unless($deleted === 1, 409, 'This draft changed before it could be deleted.');
            $audit->record('job.draft_deleted', meta: ['draft_id' => $draft, 'company_id' => $record->company_id]);
        }, attempts: 5);

        return response()->json(['data' => null]);
    }

    private function drafts(Request $request, CompanyContext $context): JobDrafts
    {
        return new JobDrafts($context->require(CompanyAccess::JOBS_MANAGE), $request->user());
    }

    private function response(object $draft, int $status = 200, array $metadata = []): JsonResponse
    {
        $data = JobDrafts::record($draft);

        return response()->json(['data' => [...$data, 'skills' => $this->skills($data['form']), ...$metadata]], $status);
    }

    private function skills(array $form): array
    {
        return Skill::query()->whereKey(array_unique(array_merge($form['required_skill_ids'] ?? [], $form['preferred_skill_ids'] ?? [])))
            ->orderBy('name')->get(['id', 'name'])->toArray();
    }
}
