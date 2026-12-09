<?php

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\ManageResumeAlerts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\StoreResumeAlertRequest;
use App\Http\Resources\Notifications\ResumeAlertResource;
use App\Models\Notifications\ResumeAlert;
use App\Queries\Notifications\ResumeAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumeAlertController extends Controller
{
    /**
     * The employer's saved resume alerts, newest first.
     */
    public function index(Request $request, ResumeAlerts $alerts): JsonResponse
    {
        return response()->json(ResumeAlertResource::collection($alerts->for($request->user()))->resolve($request));
    }

    public function store(StoreResumeAlertRequest $request, ManageResumeAlerts $alerts): JsonResponse
    {
        $alert = $alerts->create($request->user(), $request->validated());

        return response()->json((new ResumeAlertResource($alert))->resolve($request), 201);
    }

    public function destroy(Request $request, ResumeAlert $resumeAlert, ManageResumeAlerts $alerts): JsonResponse|Response
    {
        if ((int) $resumeAlert->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('jobboard_messages.alert_delete_forbidden')], 403);
        }

        $alerts->delete($resumeAlert);

        return response()->noContent();
    }
}
