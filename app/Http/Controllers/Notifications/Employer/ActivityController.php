<?php

namespace App\Http\Controllers\Notifications\Employer;

use App\Actions\Notifications\ReadAllRecruitmentNotifications;
use App\Actions\Notifications\ReadRecruitmentNotification;
use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Notifications\RecruitmentNotificationFeedRequest;
use App\Http\Resources\Notifications\NotificationPageResource;
use App\Http\Resources\Notifications\ReadNotificationResource;
use App\Http\Resources\Support\EmptyDataResource;
use App\Queries\Avatars\NotificationAvatars;
use App\Queries\Notifications\RecruitmentNotificationFeed;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;

final class ActivityController
{
    public function index(RecruitmentNotificationFeedRequest $request, CompanyContext $context, RecruitmentNotificationFeed $feed, NotificationAvatars $avatars): NotificationPageResource
    {
        $audience = $this->audience($request, $context);
        [$page, $unread] = $request->usesCursor()
            ? $feed->cursor($audience, $request->limit(30), $request->validated('cursor'), $request->onlyUnread(), $request->category())
            : $feed->paginate($audience, $request->pageNumber(), $request->onlyUnread(), $request->category());

        $avatars->attach($page->getCollection(), $audience->actor, $audience->company);

        return new NotificationPageResource($page, $unread);
    }

    public function read(CompanyFilterRequest $request, CompanyContext $context, string $notification, ReadRecruitmentNotification $read): EmptyDataResource
    {
        $read->run($this->audience($request, $context), $notification);

        return new EmptyDataResource;
    }

    public function readAll(CompanyFilterRequest $request, CompanyContext $context, ReadAllRecruitmentNotifications $read): ReadNotificationResource
    {
        $read->run($this->audience($request, $context));

        return new ReadNotificationResource(true);
    }

    private function audience(CompanyFilterRequest|RecruitmentNotificationFeedRequest $request, CompanyContext $context): RecruitmentNotificationAudience
    {
        $actor = $request->user();
        $scope = new RecruitmentScope($context->require($actor, $request->companyId()), $actor);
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
