<?php

namespace App\Http\Controllers\Notifications\Candidate;

use App\Actions\Notifications\ReadCandidateNotification;
use App\Http\Requests\Notifications\NotificationFeedRequest;
use App\Http\Resources\Notifications\NotificationPageResource;
use App\Http\Resources\Notifications\ReadNotificationResource;
use App\Queries\Notifications\CandidateNotificationFeed;
use Illuminate\Http\Request;

class NotificationController
{
    public function index(NotificationFeedRequest $request, CandidateNotificationFeed $feed): NotificationPageResource
    {
        $actor = $request->user();
        [$page, $unread] = $request->usesCursor()
            ? $feed->cursor($actor, $request->limit(20), $request->validated('cursor'))
            : $feed->paginate($actor, $request->pageNumber());

        return new NotificationPageResource($page, $unread);
    }

    public function read(Request $request, int $id, ReadCandidateNotification $read): ReadNotificationResource
    {
        $read->run($request->user(), $id);

        return new ReadNotificationResource(true);
    }
}
