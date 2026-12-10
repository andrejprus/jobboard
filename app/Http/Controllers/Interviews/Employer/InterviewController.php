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
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\Interviews\CandidateInterviewIndexRequest;
use App\Http\Requests\Interviews\CandidateInterviewResponseRequest;
use App\Http\Requests\Interviews\InterviewCalendarRequest;
use App\Http\Requests\Interviews\RecruitmentInterviewIndexRequest;
use App\Http\Requests\Interviews\ScheduleInterviewRequest;
use App\Http\Requests\Interviews\UpdateInterviewRequest;
use App\Http\Resources\Interviews\Employer\InterviewCalendarDayResource;
use App\Http\Resources\Interviews\Employer\InterviewHistoryResource;
use App\Http\Resources\Interviews\Employer\InterviewListResource;
use App\Http\Resources\Interviews\InterviewResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Queries\Interviews\InterviewQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class InterviewController
{
    public function index(RecruitmentInterviewIndexRequest $request, InterviewQuery $interviews): CompactPageCollection
    {
        $scope = $request->scope();
        $results = $interviews->employerPage($scope, $request->validated());

        return (new CompactPageCollection($results, InterviewListResource::class))
            ->additional(['meta' => ['can_manage' => $scope->can(CompanyAccess::INTERVIEWS_MANAGE)]]);
    }

    public function store(ScheduleInterviewRequest $request, ScheduleInterview $schedule): JsonResponse
    {
        $interview = $schedule->handle($request->scope(), (int) $request->validated('application_id'), InterviewSchedule::fromValidated($request->validated()));

        return (new InterviewListResource($interview))->response()->setStatusCode(201);
    }

    public function calendar(InterviewCalendarRequest $request, InterviewQuery $query): JsonResponse
    {
        return InterviewCalendarDayResource::collection($query->calendar($request->scope(), $request->validated()))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function history(CompanyPageRequest $request, CompanyContext $context, InterviewQuery $query, int $interview): JsonResponse
    {
        $actor = $request->user();
        $company = $context->require($actor, $request->companyId(), CompanyAccess::APPLICATIONS_VIEW);
        $page = $query->history(new RecruitmentScope($company, $actor), $interview, $request->pageNumber());

        return (new CompactPageCollection($page->withQueryString(), InterviewHistoryResource::class))->response()
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(
        UpdateInterviewRequest $request,
        RescheduleInterview $reschedule,
        CancelInterview $cancel,
        CompleteInterview $complete,
        int $interview,
    ): InterviewResource {
        $scope = $request->scope();
        $status = $request->validated('status');
        $record = match ($status === null ? null : InterviewStatus::from($status)) {
            InterviewStatus::Cancelled => $cancel->handle($scope, $interview),
            InterviewStatus::Completed => $complete->handle($scope, $interview),
            default => $reschedule->handle($scope, $interview, InterviewSchedule::fromValidated($request->validated())),
        };

        return new InterviewListResource($record);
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
