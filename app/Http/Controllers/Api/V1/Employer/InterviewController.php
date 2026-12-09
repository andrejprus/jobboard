<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Employer\InterviewRequest;
use App\Http\Resources\Employer\InterviewResource;
use App\Models\Recruitment\RecruitmentInterview;
use App\Models\User;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewController
{
    private const RELATIONS = ['application.job.company:id,name', 'application.job:id,company_id,title'];

    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $filters = $request->validate([
            'organizer_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);
        $results = $this->companyInterviews($scope, CompanyAccess::APPLICATIONS_VIEW)
            ->when(! empty($filters['organizer_id']), fn ($query) => $query->where('organizer_id', $filters['organizer_id']))
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('starts_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('starts_at', '<=', $filters['to']))
            ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END', [now()])
            ->orderBy('starts_at')->paginate(30)->withQueryString();

        return response()->json([
            'data' => $results->getCollection()->map(fn (RecruitmentInterview $item) => [
                ...(new InterviewResource($item))->resolve($request),
                'organizer_id' => $item->organizer_id,
            ]),
            'meta' => [
                'can_manage' => $scope->can(CompanyAccess::INTERVIEWS_MANAGE),
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'total' => $results->total(),
            ],
        ]);
    }

    public function store(InterviewRequest $request, CompanyContext $context): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $data = $request->validated();

        $interview = DB::transaction(function () use ($scope, $data) {
            $interview = new RecruitmentInterview(['company_id' => $scope->company->id, 'application_id' => $data['application_id']]);

            return $this->schedule($scope, $interview, $data);
        });

        return response()->json(['data' => (new InterviewResource($interview))->resolve($request)], 201);
    }

    public function update(InterviewRequest $request, CompanyContext $context, int $interview): InterviewResource
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $data = $request->validated();

        $record = DB::transaction(function () use ($scope, $interview, $data) {
            $record = $this->companyInterviews($scope, CompanyAccess::INTERVIEWS_MANAGE)->lockForUpdate()->findOrFail($interview);
            $status = $data['status'] ?? null;
            if (in_array($status, ['cancelled', 'completed'], true)) {
                if ($status === 'completed') {
                    abort_if($record->starts_at->isFuture() || $record->status === 'cancelled', 409, 'Only past interviews can be marked completed.');
                }
                $record->update(['status' => $status, 'proposed_at' => null]);
                RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'interview.'.$status, 'interview', $record->id);

                return $record;
            }

            return $this->schedule($scope, $record, $data);
        });

        return new InterviewResource($record);
    }

    public function candidateIndex(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'application_id' => ['nullable', 'integer', 'min:1'],
            'interview_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return InterviewResource::collection(
            $this->candidateInterviews($request)
                ->when(isset($filters['application_id']), fn (Builder $query) => $query->where('application_id', $filters['application_id']))
                ->when(isset($filters['interview_id']), fn (Builder $query) => $query->whereKey($filters['interview_id']))
                ->latest('starts_at')->paginate(30)->withQueryString(),
        );
    }

    public function candidateRespond(Request $request, int $interview): InterviewResource
    {
        $response = $request->validate([
            'status' => ['required', Rule::in(['accepted', 'declined', 'reschedule_requested'])],
            'proposed_at' => ['nullable', 'required_if:status,reschedule_requested', 'date', 'after:now'],
        ]);

        $record = DB::transaction(function () use ($request, $interview, $response) {
            $record = $this->candidateInterviews($request)->lockForUpdate()->findOrFail($interview);
            abort_if(
                $record->status === 'cancelled' || $record->starts_at->isPast() || $record->application->withdrawn_at !== null,
                409,
                'This interview is no longer accepting responses.',
            );
            $record->update([
                'status' => $response['status'],
                'proposed_at' => $response['status'] === 'reschedule_requested' ? Carbon::parse($response['proposed_at'])->utc() : null,
            ]);
            RecruitmentActivity::record($record->company_id, $request->user()->id, 'interview.responded', 'interview', $record->id, ['status' => $record->status]);

            return $record;
        });

        return new InterviewResource($record);
    }

    private function schedule(RecruitmentScope $scope, RecruitmentInterview $interview, array $data): RecruitmentInterview
    {
        $application = $scope->applications(CompanyAccess::INTERVIEWS_MANAGE)->findOrFail($interview->application_id);
        abort_if($application->withdrawn_at !== null, 409);
        $organizer = User::find($data['organizer_id'] ?? $interview->organizer_id ?? $scope->actor->id);
        if (! $organizer || ! CompanyAccess::allows($organizer, $scope->company, CompanyAccess::APPLICATIONS_VIEW, $application->job_id)) {
            throw ValidationException::withMessages(['organizer_id' => 'Choose an active team member permitted to work on this vacancy.']);
        }

        $start = Carbon::parse($data['starts_at'])->utc();
        $end = Carbon::parse($data['ends_at'])->utc();
        $conflict = RecruitmentInterview::query()->whereIn('status', ['invited', 'accepted', 'reschedule_requested'])
            ->when($interview->exists, fn (Builder $query) => $query->whereKeyNot($interview->id))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->where(fn (Builder $query) => $query->where('organizer_id', $organizer->id)
                ->orWhereHas('application', fn (Builder $applicationQuery) => $applicationQuery->where('user_id', $application->user_id)->whereNull('withdrawn_at')))
            ->exists();
        if ($conflict) {
            throw ValidationException::withMessages(['starts_at' => 'The candidate or organizer already has an interview during this time.']);
        }

        $activity = $interview->exists ? 'interview.rescheduled' : 'interview.scheduled';
        $interview->fill([
            'organizer_id' => $organizer->id, 'starts_at' => $start, 'ends_at' => $end,
            'proposed_at' => null, 'timezone' => $data['timezone'] ?? $interview->timezone ?? 'UTC', 'format' => $data['format'],
            'location' => $data['location'] ?? null, 'contact' => $data['contact'] ?? null,
            'instructions' => $data['instructions'] ?? null, 'status' => 'invited',
        ]);
        $interview->save();
        RecruitmentActivity::record($scope->company->id, $scope->actor->id, $activity, 'interview', $interview->id);

        return $interview->load(self::RELATIONS);
    }

    private function companyInterviews(RecruitmentScope $scope, string $ability): Builder
    {
        return RecruitmentInterview::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications($ability)->select('applications.id'))
            ->with(self::RELATIONS);
    }

    private function candidateInterviews(Request $request): Builder
    {
        return RecruitmentInterview::query()
            ->whereHas('application', fn (Builder $query) => $query->whereBelongsTo($request->user(), 'user'))
            ->with(self::RELATIONS);
    }
}
