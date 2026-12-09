<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Support\Cabinets\CandidateVisibility;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TalentPoolController
{
    public function lists(CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::TALENT_MANAGE);
        $lists = DB::table('recruitment_talent_lists')->where('company_id', $company->id)
            ->orderBy('name')->paginate(25, ['id', 'name', 'category']);

        return response()->json(['data' => $lists->items(), 'meta' => ['current_page' => $lists->currentPage(), 'last_page' => $lists->lastPage()]]);
    }

    public function createList(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::TALENT_MANAGE);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'category' => ['nullable', 'string', 'max:150']]);
        $inserted = DB::table('recruitment_talent_lists')->insertOrIgnore([
            ...$data, 'company_id' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_if(! $inserted, 409, 'A list with this name already exists.');

        $list = DB::table('recruitment_talent_lists')->where('company_id', $company->id)->where('name', $data['name'])
            ->first(['id', 'name', 'category']);

        return response()->json(['data' => $list], 201);
    }

    public function entries(Request $request, CompanyContext $context, int $list): JsonResponse
    {
        $scope = $this->scope($request, $context, $list);
        $records = $this->entriesQuery($scope, $list)
            ->orderBy('users.name')->orderBy('recruitment_talent_entries.id')->paginate(25);
        $data = $records->getCollection()->map(fn (object $row) => $this->entry($row));

        return response()->json(['data' => $data, 'meta' => ['current_page' => $records->currentPage(), 'last_page' => $records->lastPage()]]);
    }

    public function saveEntry(Request $request, CompanyContext $context, int $list, int $application): JsonResponse
    {
        $scope = $this->scope($request, $context, $list);
        $data = $request->validate([
            'tags' => ['nullable', 'array', 'max:12'],
            'tags.*' => ['required', 'string', 'distinct', 'max:40'],
            'note' => ['nullable', 'string', 'max:4000'],
            'remind_at' => ['nullable', 'date', 'after:now', 'before_or_equal:retain_until'],
            'retain_until' => ['required', 'date', 'after:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);
        $record = $scope->applications(CompanyAccess::TALENT_MANAGE)->whereNull('withdrawn_at')->with('user')->findOrFail($application);
        if (! CandidateVisibility::allows($record->user, $scope->company)) {
            throw ValidationException::withMessages(['application' => 'The candidate has not made this profile available to the company.']);
        }

        DB::table('recruitment_talent_entries')->upsert([[
            'list_id' => $list, 'application_id' => $record->id, 'tags' => json_encode($data['tags'] ?? [], JSON_THROW_ON_ERROR),
            'note' => $data['note'] ?? null, 'processing_basis' => 'submitted_application',
            'retain_until' => Carbon::parse($data['retain_until'])->utc()->endOfDay(),
            'remind_at' => isset($data['remind_at']) ? Carbon::parse($data['remind_at'])->utc() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['list_id', 'application_id'], ['tags', 'note', 'retain_until', 'remind_at', 'updated_at']);

        return response()->json(['data' => $this->entry($this->entriesQuery($scope, $list)->where('application_id', $application)->first())]);
    }

    public function removeEntry(Request $request, CompanyContext $context, int $list, int $application): JsonResponse
    {
        $this->scope($request, $context, $list);
        DB::table('recruitment_talent_entries')->where(['list_id' => $list, 'application_id' => $application])->delete();

        return response()->json(['data' => null]);
    }

    private function scope(Request $request, CompanyContext $context, int $list): RecruitmentScope
    {
        $company = $context->require(CompanyAccess::TALENT_MANAGE);
        abort_unless(DB::table('recruitment_talent_lists')->where('company_id', $company->id)->where('id', $list)->exists(), 404);

        return new RecruitmentScope($company, $request->user());
    }

    private function entriesQuery(RecruitmentScope $scope, int $list): Builder
    {
        return DB::table('recruitment_talent_entries')->where('list_id', $list)
            ->where('retain_until', '>', now())
            ->join('applications', 'applications.id', '=', 'recruitment_talent_entries.application_id')
            ->join('users', 'users.id', '=', 'applications.user_id')
            ->whereNull('applications.withdrawn_at')
            ->whereIn('applications.id', $scope->applications(CompanyAccess::TALENT_MANAGE)->select('applications.id'))
            ->whereIn('users.id', CandidateVisibility::query($scope->company)->select('users.id'))
            ->select(['recruitment_talent_entries.*', 'users.name as candidate_name']);
    }

    private function entry(object $row): array
    {
        return [
            'id' => $row->id, 'application_id' => $row->application_id, 'candidate_name' => $row->candidate_name,
            'tags' => json_decode($row->tags ?? '[]', true, flags: JSON_THROW_ON_ERROR), 'note' => $row->note,
            'processing_basis' => $row->processing_basis, 'retain_until' => $row->retain_until, 'remind_at' => $row->remind_at,
        ];
    }
}
