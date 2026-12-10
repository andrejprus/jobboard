<?php

namespace App\Http\Controllers\Notifications\Candidate;

use App\Actions\Notifications\ReadAllCandidateNotifications;
use App\Actions\Notifications\ReadCandidateNotification;
use App\Http\Requests\Notifications\CandidateNotificationFeedRequest;
use App\Http\Resources\Notifications\NotificationPageResource;
use App\Http\Resources\Notifications\ReadNotificationResource;
use App\Queries\Notifications\CandidateNotificationFeed;
use Illuminate\Http\Request;

class NotificationController
{
    public function index(CandidateNotificationFeedRequest $request, CandidateNotificationFeed $feed): NotificationPageResource
    {
        $actor = $request->user();
        [$page, $unread] = $request->usesCursor()
            ? $feed->cursor($actor, $request->limit(20), $request->validated('cursor'), $request->onlyUnread(), $request->category())
            : $feed->paginate($actor, $request->pageNumber(), $request->onlyUnread(), $request->category());

        return new NotificationPageResource($page, $unread);
    }

    public function read(Request $request, int $id, ReadCandidateNotification $read): ReadNotificationResource
    {
        $read->run($request->user(), $id);

        return new ReadNotificationResource(true);
    }

    public function readAll(Request $request, ReadAllCandidateNotifications $read): ReadNotificationResource
    {
        $read->run($request->user());

        return new ReadNotificationResource(true);
    }
}
