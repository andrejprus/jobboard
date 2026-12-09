<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Requests\Admin\FileReportRequest;
use App\Http\Requests\Admin\SensitiveAccessRequest;
use App\Http\Requests\Admin\UpdateReportRequest;
use App\Http\Resources\Admin\ReportAdminResource;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Support\Admin\AdminHistory;
use App\Support\Audit\AuditLogger;
use App\Support\Cabinets\CandidateVisibility;
use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ModerationController
{
    public function index(AdminFilters $request): AnonymousResourceCollection
    {
        $query = $this->query();
        if ($status = $request->validated('status')) {
            $query->where('reports.status', $status);
        }

        return ReportAdminResource::collection($query->latest('reports.created_at')->latest('reports.id')
            ->paginate($request->pageSize())->withQueryString());
    }

    public function show(Request $request, Report $report): JsonResponse
    {
        $report = $this->query()->whereKey($report->id)->firstOrFail();

        return response()->json(['data' => [
            ...(new ReportAdminResource($report))->resolve($request),
            'history' => AdminHistory::for($report, ['report']),
        ]]);
    }

    public function update(UpdateReportRequest $request, Report $report, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        if ($assignee = $request->assignee()) {
            abort_unless($assignee->can('admin.moderation'), 422, __('admin_validation.assignee_cannot_moderate'));
        }

        DB::transaction(function () use ($request, $data, $report, $audit) {
            $report->refresh();

            if (isset($data['status'])) {
                $closed = $data['status'] !== 'open';
                $report->forceFill([
                    'status' => $data['status'],
                    'resolution_note' => $closed ? $data['resolution_note'] : null,
                    'resolved_at' => $closed ? now() : null,
                    'resolved_by' => $closed ? $request->user()->id : null,
                ])->save();
            }

            $assignment = array_intersect_key($data, ['assignee_id' => true, 'priority' => true]);
            if ($assignment !== []) {
                DB::table('report_assignments')->upsert([[
                    'report_id' => $report->id, ...$assignment, 'created_at' => now(), 'updated_at' => now(),
                ]], ['report_id'], [...array_keys($assignment), 'updated_at']);
            }

            $audit->record('report.updated', $report, array_intersect_key($data, ['status' => true, ...$assignment]));
        }, 3);

        return $this->show($request, $report);
    }

    public function reviewMessage(SensitiveAccessRequest $request, Report $report, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        abort_unless($report->reportable_type === Message::class, 404);
        $message = Message::query()->findOrFail($report->reportable_id);

        $audit->recordSensitive('report.message_reviewed', $report, $data['justification'], ['message_id' => $message->id]);

        return response()->json(['data' => [
            'id' => $message->id, 'sender_id' => $message->sender_id, 'content' => $message->content,
            'created_at' => $message->created_at?->toISOString(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function file(FileReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $target = match ($data['target_type']) {
            'job' => JobListing::query()->publiclyVisible()->findOrFail($data['target_id']),
            'company' => Company::query()->findOrFail($data['target_id']),
            'candidate' => CandidateVisibility::query($this->reportingCompany($actor, $data))
                ->findOrFail($data['target_id']),
            'message' => $this->participantMessage($actor, $data['target_id']),
        };
        $report = Report::create([
            'reporter_id' => $actor->id, 'reportable_type' => $target->getMorphClass(), 'reportable_id' => $target->getKey(),
            'reason' => $data['reason'], 'details' => $data['details'] ?? null,
        ]);

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status?->value ?? 'open']], 201);
    }

    private function reportingCompany(User $actor, array $data): ?Company
    {
        if (! $actor->isEmployer()) {
            return null;
        }

        $company = CompanyAccess::resolve($actor, isset($data['company_id']) ? (int) $data['company_id'] : null);
        abort_unless($company && CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }

    private function participantMessage(User $actor, int $id): Message
    {
        $message = Message::query()->with('conversation.jobListing.company', 'conversation.company')->findOrFail($id);
        abort_unless(Gate::forUser($actor)->allows('view', $message->conversation), 404);

        return $message;
    }

    private function query(): Builder
    {
        return Report::query()->select('reports.*')
            ->leftJoin('report_assignments', 'report_assignments.report_id', '=', 'reports.id')
            ->addSelect('report_assignments.assignee_id', 'report_assignments.priority');
    }
}
