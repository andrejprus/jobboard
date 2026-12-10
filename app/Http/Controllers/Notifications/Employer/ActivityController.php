<?php

namespace App\Http\Controllers\Notifications\Employer;

use App\Actions\Notifications\ReadRecruitmentNotification;
use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Notifications\RecruitmentNotificationFeedRequest;
use App\Http\Resources\Notifications\NotificationPageResource;
use App\Http\Resources\Support\EmptyDataResource;
use App\Queries\Notifications\RecruitmentNotificationFeed;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;

final class ActivityController
{
    public function index(RecruitmentNotificationFeedRequest $request, CompanyContext $context, RecruitmentNotificationFeed $feed): NotificationPageResource
    {
        $actor = $request->user();
        $scope = new RecruitmentScope($context->require($actor, $request->companyId()), $actor);
        $audience = $this->audience($scope);
        [$page, $unread] = $request->usesCursor()
            ? $feed->cursor($audience, $request->limit(30), $request->validated('cursor'))
            : $feed->paginate($audience, $request->pageNumber());

        return new NotificationPageResource($page, $unread);
    }

    public function read(CompanyFilterRequest $request, CompanyContext $context, string $notification, ReadRecruitmentNotification $read): EmptyDataResource
    {
        $actor = $request->user();
        $scope = new RecruitmentScope($context->require($actor, $request->companyId()), $actor);
        $read->run($this->audience($scope), $notification);

        return new EmptyDataResource;
    }

    private function audience(RecruitmentScope $scope): RecruitmentNotificationAudience
    {
        $canManageTasks = $scope->can(CompanyAccess::TASKS_MANAGE);
        $assignedTasksOnly = $canManageTasks && CompanyAccess::isAssignedOnly($scope->actor, $scope->company);

        return new RecruitmentNotificationAudience(
            $scope->actor,
            $scope->company,
            $scope->can(CompanyAccess::TEAM_MANAGE),
            $scope->can(CompanyAccess::APPLICATIONS_VIEW) ? $scope->applications() : null,
            $scope->can(CompanyAccess::OFFERS_VIEW) ? $scope->applications(CompanyAccess::OFFERS_VIEW) : null,
            $canManageTasks,
            $assignedTasksOnly ? $scope->jobs(CompanyAccess::TASKS_MANAGE) : null,
        );
    }
}
