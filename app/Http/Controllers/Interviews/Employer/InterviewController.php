<?php

namespace App\Http\Controllers\Interviews\Employer;

use App\Actions\Interviews\CancelInterview;
use App\Actions\Interviews\CompleteInterview;
use App\Actions\Interviews\RescheduleInterview;
use App\Actions\Interviews\RespondToInterview;
use App\Actions\Interviews\ScheduleInterview;
use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewResponse;
use App\Enums\Interviews\InterviewStatus;
use App\Http\Requests\Interviews\CandidateInterviewIndexRequest;
use App\Http\Requests\Interviews\CandidateInterviewResponseRequest;
use App\Http\Requests\Interviews\RecruitmentInterviewIndexRequest;
use App\Http\Requests\Interviews\ScheduleInterviewRequest;
use App\Http\Requests\Interviews\UpdateInterviewRequest;
use App\Http\Resources\Interviews\Employer\InterviewResource;
use App\Models\Interviews\RecruitmentInterview;
use App\Queries\Interviews\InterviewQuery;
use App\Services\CompanyTeams\CompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class InterviewController
{
    public function index(RecruitmentInterviewIndexRequest $request, InterviewQuery $interviews): JsonResponse
    {
        $scope = $request->scope();
        $results = $interviews->employerPage($scope, $request->validated());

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

    public function store(ScheduleInterviewRequest $request, ScheduleInterview $schedule): JsonResponse
    {
        $interview = $schedule->handle($request->scope(), (int) $request->validated('application_id'), InterviewSchedule::fromValidated($request->validated()));

        return response()->json(['data' => (new InterviewResource($interview))->resolve($request)], 201);
    }

    public function update(
        UpdateInterviewRequest $request,
        RescheduleInterview $reschedule,
        CancelInterview $cancel,
        CompleteInterview $complete,
        int $interview,
    ): InterviewResource {
        $scope = $request->scope();
        $record = match ($request->validated('status')) {
            InterviewStatus::Cancelled->value => $cancel->handle($scope, $interview),
            InterviewStatus::Completed->value => $complete->handle($scope, $interview),
            default => $reschedule->handle($scope, $interview, InterviewSchedule::fromValidated($request->validated())),
        };

        return new InterviewResource($record);
    }

    public function candidateIndex(CandidateInterviewIndexRequest $request, InterviewQuery $interviews): AnonymousResourceCollection
    {
        return InterviewResource::collection(
            $interviews->candidatePage($request->user(), $request->validated())->withQueryString(),
        );
    }

    public function candidateRespond(CandidateInterviewResponseRequest $request, RespondToInterview $respond, int $interview): InterviewResource
    {
        $proposed = $request->validated('proposed_at');

        return new InterviewResource($respond->handle(
            $request->user(),
            $interview,
            InterviewResponse::from($request->validated('status')),
            $proposed === null ? null : CarbonImmutable::parse($proposed)->utc(),
        ));
    }
}
