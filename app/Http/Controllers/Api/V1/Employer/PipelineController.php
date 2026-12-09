<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Resources\Employer\ApplicationEmployerResource;
use App\Models\Application;
use App\Support\BooleanSearch;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\ApplicationQuery;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentScope;
use App\Support\Recruitment\RecruitmentStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PipelineController
{
    public function applications(Request $request, CompanyContext $context): AnonymousResourceCollection
    {
        $scope = $this->scope($request, $context);
        $filters = $request->validate([
            'job_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $query = ApplicationQuery::cards($scope);
        if (! empty($filters['job_id'])) {
            $query->where('applications.job_id', $filters['job_id']);
        }
        if (! empty($filters['search'])) {
            $query->whereHas('user', fn ($user) => BooleanSearch::whereContains($user, 'name', $filters['search']));
        }

        return ApplicationEmployerResource::collection(
            $query->latest('applications.created_at')->orderByDesc('applications.id')->paginate($filters['per_page'] ?? 20)->withQueryString(),
        );
    }

    public function show(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $record = ApplicationQuery::cards($scope)->findOrFail($application);
        $record->setAttribute('show_application_details', true);
        $notes = $scope->can(CompanyAccess::NOTES_VIEW)
            ? DB::table('recruitment_notes')->where('application_id', $record->id)->latest('id')
                ->limit(100)->get(['id', 'author_id', 'body', 'created_at'])
            : [];
        $history = DB::table('recruitment_stage_transitions')->where('company_id', $scope->company->id)
            ->where('application_id', $record->id)->latest('id')->limit(100)
            ->get(['id', 'actor_id', 'from_stage', 'to_stage', 'public_status', 'created_at']);

        return response()->json(['data' => [
            ...(new ApplicationEmployerResource($record))->resolve($request),
            'notes' => $notes,
            'history' => $history,
            'can_manage' => $scope->can(CompanyAccess::APPLICATIONS_MANAGE),
            'can_write_notes' => $scope->can(CompanyAccess::NOTES_VIEW) && $scope->can(CompanyAccess::APPLICATIONS_MANAGE),
            'can_score' => $scope->can(CompanyAccess::SCORECARDS_WRITE),
        ]]);
    }

    public function pipeline(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $filters = $request->validate(['job_id' => ['nullable', 'integer', 'min:1']]);
        $query = ApplicationQuery::cards($scope)->whereNull('applications.withdrawn_at')
            ->when(! empty($filters['job_id']), fn ($query) => $query->where('applications.job_id', $filters['job_id']));
        $stages = RecruitmentStage::forCompany($scope->company->id);
        $stageCounts = (clone $query)->withoutEagerLoads()
            ->select(['cases.stage_key', 'applications.status', DB::raw('COUNT(*) AS aggregate')])
            ->groupBy('cases.stage_key', 'applications.status')->get()
            ->groupBy(fn (Application $row) => RecruitmentStage::currentKey($row, $stages))
            ->map(fn ($rows) => $rows->sum('aggregate'));

        $stageCards = $query->latest('applications.created_at')->orderByDesc('applications.id')
            ->paginate(60)->withQueryString();

        $cards = $stageCards->getCollection()
            ->groupBy(fn (Application $application) => RecruitmentStage::currentKey($application, $stages));

        return response()->json([
            'data' => $stages->map(fn (array $stage) => [
                ...$stage,
                'count' => (int) $stageCounts->get($stage['key'], 0),
                'applications' => ApplicationEmployerResource::collection($cards->get($stage['key'], collect()))->resolve($request),
            ]),
            'meta' => [
                'can_manage_stages' => $scope->can(CompanyAccess::STAGES_MANAGE),
                'can_move_cards' => $scope->can(CompanyAccess::APPLICATIONS_MANAGE),
                'current_page' => $stageCards->currentPage(),
                'last_page' => $stageCards->lastPage(),
                'total' => $stageCards->total(),
            ],
        ]);
    }

    public function stages(CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::APPLICATIONS_VIEW);

        return response()->json(['data' => RecruitmentStage::forCompany($company->id)]);
    }

    public function updateStages(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::STAGES_MANAGE);
        $data = $request->validate([
            'stages' => ['required', 'array', 'min:2', 'max:20'],
            'stages.*' => ['required', 'array:key,name,public_status'],
            'stages.*.key' => ['required', 'string', 'distinct', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'],
            'stages.*.name' => ['required', 'string', 'max:60'],
            'stages.*.public_status' => ['nullable', Rule::in(RecruitmentStage::PUBLIC_STATUSES)],
        ]);
        $stages = array_values($data['stages']);
        if (($stages[0]['public_status'] ?? null) !== 'pending') {
            throw ValidationException::withMessages(['stages' => 'The first stage must use the Sent application status.']);
        }

        DB::transaction(function () use ($company, $stages, $request) {
            $keys = array_column($stages, 'key');
            if (DB::table('recruitment_cases')->where('company_id', $company->id)->whereNotIn('stage_key', $keys)->exists()) {
                throw ValidationException::withMessages(['stages' => 'Move candidates out of any stage before removing it.']);
            }
            $rows = [];
            foreach ($stages as $position => $stage) {
                $rows[] = [...$stage, 'public_status' => $stage['public_status'] ?? null, 'company_id' => $company->id, 'position' => $position];
            }
            DB::table('recruitment_stages')->where('company_id', $company->id)->whereNotIn('key', $keys)->delete();
            DB::table('recruitment_stages')->upsert($rows, ['company_id', 'key'], ['name', 'public_status', 'position']);
            RecruitmentActivity::record($company->id, $request->user()->id, 'pipeline.stages_updated', 'company', $company->id, ['stages' => $keys]);
        });

        return response()->json(['data' => RecruitmentStage::forCompany($company->id)]);
    }

    public function move(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $data = $request->validate([
            'stage_key' => ['required', 'string', 'max:40'],
            'closing_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = DB::transaction(function () use ($scope, $application, $data) {
            $record = ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            abort_if($record->withdrawn_at !== null, 409, 'This application was withdrawn.');
            $stages = RecruitmentStage::forCompany($scope->company->id);
            $stage = $stages->firstWhere('key', $data['stage_key']);
            if ($stage === null) {
                throw ValidationException::withMessages(['stage_key' => 'Choose a stage configured for this company.']);
            }

            $previous = RecruitmentStage::currentKey($record, $stages);
            if ($previous === $stage['key']) {
                $record->setAttribute('stage_key', $previous);

                return $record;
            }

            $changedAt = now();
            $case = DB::table('recruitment_cases')->where('application_id', $record->id)->first();
            $status = $stage['public_status'] ?? $record->public_status ?? $record->status;
            $values = [
                'company_id' => $scope->company->id,
                'stage_key' => $stage['key'],
                'public_status' => $status,
                'closing_reason' => in_array($status, ['closed', 'rejected'], true) ? ($data['closing_reason'] ?? null) : null,
                'stage_changed_at' => $changedAt,
                'updated_at' => $changedAt,
            ];
            DB::table('recruitment_cases')->updateOrInsert(['application_id' => $record->id], [
                ...$values, 'created_at' => $case->created_at ?? $changedAt,
            ]);
            DB::table('recruitment_stage_transitions')->insert([
                'application_id' => $record->id,
                'company_id' => $scope->company->id,
                'actor_id' => $scope->actor->id,
                'from_stage' => $previous,
                'to_stage' => $stage['key'],
                'public_status' => $status === ($record->public_status ?? $record->status) ? null : $status,
                'created_at' => $changedAt,
            ]);

            return ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        });

        return response()->json(['data' => (new ApplicationEmployerResource($record))->resolve($request)]);
    }

    public function viewed(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        DB::transaction(function () use ($scope, $application): void {
            $record = ApplicationQuery::withCases($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            if ($record->withdrawn_at !== null || ($record->public_status ?? $record->status) !== 'pending') {
                return;
            }

            $changed = now();
            $stage = RecruitmentStage::currentKey($record, RecruitmentStage::forCompany($scope->company->id));
            $key = ['application_id' => $record->id];
            $case = DB::table('recruitment_cases')->where($key);
            if ($case->exists()) {
                $case->update(['public_status' => 'viewed', 'updated_at' => $changed]);
            } else {
                DB::table('recruitment_cases')->insert([
                    ...$key, 'company_id' => $scope->company->id, 'stage_key' => $stage,
                    'stage_changed_at' => $record->created_at, 'public_status' => 'viewed',
                    'created_at' => $changed, 'updated_at' => $changed,
                ]);
            }
            DB::table('recruitment_stage_transitions')->insert([
                ...$key, 'company_id' => $scope->company->id, 'actor_id' => $scope->actor->id,
                'from_stage' => $stage, 'to_stage' => $stage, 'public_status' => 'viewed', 'created_at' => $changed,
            ]);
        }, attempts: 3);

        return response()->json(['data' => null]);
    }

    public function assign(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $data = $request->validate(['assigned_to' => ['present', 'nullable', 'integer', 'min:1']]);
        $assignedTo = isset($data['assigned_to']) ? (int) $data['assigned_to'] : null;
        $record = DB::transaction(function () use ($scope, $application, $assignedTo) {
            $record = ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            abort_if($record->withdrawn_at !== null, 409);
            $scope->assertAssignable($assignedTo, $record->job_id);
            $stages = RecruitmentStage::forCompany($scope->company->id);
            $now = now();
            $case = DB::table('recruitment_cases')->where('application_id', $record->id);
            if ($case->exists()) {
                $case->update(['assigned_to' => $assignedTo, 'updated_at' => $now]);
            } else {
                DB::table('recruitment_cases')->insert([
                    'application_id' => $record->id, 'company_id' => $scope->company->id,
                    'stage_key' => RecruitmentStage::currentKey($record, $stages), 'public_status' => $record->status,
                    'assigned_to' => $assignedTo, 'stage_changed_at' => $record->created_at,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'application.assigned', 'application', $record->id, ['assigned_to' => $assignedTo]);

            return ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        });

        return response()->json(['data' => (new ApplicationEmployerResource($record))->resolve($request)]);
    }

    public function note(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        abort_unless($scope->can(CompanyAccess::NOTES_VIEW), 403);
        $scope->applications(CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        $data = $request->validate(['body' => ['required', 'string', 'max:6000']]);

        $id = DB::table('recruitment_notes')->insertGetId([
            'application_id' => $application, 'author_id' => $scope->actor->id, 'body' => $data['body'], 'created_at' => now(),
        ]);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    private function scope(Request $request, CompanyContext $context): RecruitmentScope
    {
        return new RecruitmentScope($context->require(), $request->user());
    }
}
