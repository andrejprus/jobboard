<?php

namespace App\Http\Controllers\Notifications\Candidate;

use App\Actions\Notifications\ReadCandidateNotification;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Notifications\NotificationPageResource;
use App\Queries\Notifications\CandidateNotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function index(PageRequest $request, CandidateNotificationFeed $feed): NotificationPageResource
    {
        [$page, $unread] = $feed->paginate($request->user(), $request->pageNumber());

        return new NotificationPageResource($page, $unread);
    }

    public function read(Request $request, int $id, ReadCandidateNotification $read): JsonResponse
    {
        $read->run($request->user(), $id);

        return response()->json(['data' => ['read' => true]]);
    }
}
