<?php

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\ManageResumeAlerts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\ResumeAlertFeedRequest;
use App\Http\Requests\Notifications\StoreResumeAlertRequest;
use App\Http\Resources\Notifications\ResumeAlertResource;
use App\Http\Resources\Support\MessageResource;
use App\Http\Resources\Support\UnwrappedResourceCollection;
use App\Models\Notifications\ResumeAlert;
use App\Queries\Candidates\ResumeAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumeAlertController extends Controller
{
    /**
     * The employer's saved resume alerts, newest first.
     */
    public function index(ResumeAlertFeedRequest $request, ResumeAlerts $alerts): JsonResponse
    {
        $page = $alerts->paginate($request->user(), (int) $request->validated('limit', 50), $request->validated('cursor'));
        $next = $page->appends($request->safe()->only(['limit']))->nextPageUrl();
        $response = (new UnwrappedResourceCollection($page->getCollection(), ResumeAlertResource::class))->response()
            ->header('Cache-Control', 'private, no-store');
        if ($next !== null) {
            $response->header('Link', '<'.$next.'>; rel="next"');
        }

        return $response;
    }

    public function store(StoreResumeAlertRequest $request, ManageResumeAlerts $alerts, ResumeAlerts $query): JsonResponse
    {
        $alert = $alerts->create($request->user(), $request->validated());

        return (new ResumeAlertResource($query->labeled($alert)))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, ResumeAlert $resumeAlert, ManageResumeAlerts $alerts): JsonResponse|Response
    {
        if ($resumeAlert->company_id !== null || (int) $resumeAlert->user_id !== (int) $request->user()->id) {
            return (new MessageResource(__('jobboard_messages.alert_delete_forbidden')))->response()->setStatusCode(403);
        }

        $alerts->delete($resumeAlert);

        return response()->noContent();
    }
}
