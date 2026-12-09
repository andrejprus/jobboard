<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScorecardController
{
    public function templates(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $data = DB::table('recruitment_scorecard_templates')->where('company_id', $scope->company->id)
            ->orderBy('name')->limit(100)->get()->map(fn (object $row) => $this->template($row));

        return response()->json(['data' => $data, 'can_manage' => $scope->can(CompanyAccess::STAGES_MANAGE)]);
    }

    public function createTemplate(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        abort_unless($scope->can(CompanyAccess::STAGES_MANAGE), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'criteria' => ['required', 'array', 'between:1,15'],
            'criteria.*' => ['required', 'string', 'distinct', 'max:100'],
        ]);
        $data['criteria'] = json_encode(array_values($data['criteria']), JSON_THROW_ON_ERROR);
        $id = DB::table('recruitment_scorecard_templates')->insertGetId([
            ...$data, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['data' => $this->template(DB::table('recruitment_scorecard_templates')->find($id))], 201);
    }

    public function index(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $scope->applications(CompanyAccess::SCORECARDS_WRITE)->findOrFail($application);

        return response()->json(['data' => $this->rows($scope, [$application])]);
    }

    public function compare(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = $this->scope($request, $context);
        abort_unless($scope->can(CompanyAccess::NOTES_VIEW), 403);
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'application_ids' => ['required', 'array', 'between:2,8'],
            'application_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $template = $this->forCompany($scope, $data['template_id']);
        if ($scope->applications(CompanyAccess::SCORECARDS_WRITE)->whereKey($data['application_ids'])->count() !== count($data['application_ids'])) {
            abort(404);
        }

        return response()->json(['data' => $this->rows($scope, $data['application_ids'], $template->id), 'template' => $this->template($template)]);
    }

    public function save(Request $request, CompanyContext $context, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context);
        $record = $scope->applications(CompanyAccess::SCORECARDS_WRITE)->with('job:id,category_id')->findOrFail($application);
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'ratings' => ['required', 'array', 'between:1,15'],
            'ratings.*' => ['required', 'array:criterion,score,comment'],
            'ratings.*.criterion' => ['required', 'string', 'distinct', 'max:100'],
            'ratings.*.score' => ['required', 'integer', 'between:1,5'],
            'ratings.*.comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $template = $this->forCompany($scope, $data['template_id']);
        $criteria = $this->template($template)['criteria'];
        $submitted = array_column($data['ratings'], 'criterion');
        if (array_diff($criteria, $submitted) || array_diff($submitted, $criteria)) {
            throw ValidationException::withMessages(['ratings' => 'Provide one rating for every criterion in the template.']);
        }
        if ($template->category_id !== null && (int) $template->category_id !== (int) $record->job->category_id) {
            throw ValidationException::withMessages(['template_id' => 'Choose a scorecard template for this job category.']);
        }

        $key = ['template_id' => $template->id, 'application_id' => $application, 'author_id' => $scope->actor->id];
        DB::transaction(function () use ($scope, $data, $key, $application) {
            DB::table('recruitment_scorecards')->upsert([[
                ...$key, 'ratings' => json_encode(array_values($data['ratings']), JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['application_id', 'template_id', 'author_id'], ['ratings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'scorecard.saved', 'application', $application);
        });

        return response()->json(['data' => $this->rows($scope, [$application], $template->id)]);
    }

    private function scope(Request $request, CompanyContext $context): RecruitmentScope
    {
        return new RecruitmentScope($context->require(CompanyAccess::SCORECARDS_WRITE), $request->user());
    }

    private function forCompany(RecruitmentScope $scope, int $id): object
    {
        $template = DB::table('recruitment_scorecard_templates')->where('company_id', $scope->company->id)->find($id);
        abort_if($template === null, 404);

        return $template;
    }

    private function template(object $row): array
    {
        return ['id' => $row->id, 'name' => $row->name, 'category_id' => $row->category_id, 'criteria' => json_decode($row->criteria, true, flags: JSON_THROW_ON_ERROR)];
    }

    private function rows(RecruitmentScope $scope, array $applicationIds, ?int $templateId = null): array
    {
        return DB::table('recruitment_scorecards as scores')
            ->join('recruitment_scorecard_templates as templates', 'templates.id', '=', 'scores.template_id')
            ->leftJoin('users AS authors', 'authors.id', '=', 'scores.author_id')
            ->where('templates.company_id', $scope->company->id)
            ->whereIn('scores.application_id', $applicationIds)
            ->when(! $scope->can(CompanyAccess::NOTES_VIEW), fn ($query) => $query->where('scores.author_id', $scope->actor->id))
            ->when($templateId !== null, fn ($query) => $query->where('scores.template_id', $templateId))
            ->latest('scores.created_at')->limit(100)
            ->get(['scores.id', 'scores.application_id', 'scores.template_id', 'scores.ratings', 'scores.created_at', 'authors.name AS author', 'templates.name AS template'])
            ->map(fn (object $row) => [...(array) $row, 'ratings' => json_decode($row->ratings, true, flags: JSON_THROW_ON_ERROR)])
            ->all();
    }
}
