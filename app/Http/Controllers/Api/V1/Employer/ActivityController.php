<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\ApplicationQuery;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ActivityController
{
    public function index(Request $request, CompanyContext $context): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $entries = $this->feed($scope);
        $unread = (clone $entries)->whereNull('reads.read_at')->count();
        $results = $entries->latest('feed.created_at')->orderByDesc('feed.id')->paginate(30);

        return response()->json(['data' => $results->items(), 'meta' => [
            'current_page' => $results->currentPage(), 'last_page' => $results->lastPage(), 'total' => $results->total(),
            'unread' => $unread,
        ]]);
    }

    public function read(Request $request, CompanyContext $context, string $notification): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        abort_unless($this->feed($scope)->where('feed.id', $notification)->exists(), 404);

        DB::table('recruitment_notification_reads')->insertOrIgnore([
            'user_id' => $scope->actor->id, 'company_id' => $scope->company->id,
            'notification_key' => $notification, 'read_at' => now(),
        ]);

        return response()->json(['data' => null]);
    }

    private function feed(RecruitmentScope $scope): Builder
    {
        $activity = DB::table('recruitment_activities as activity')->where('activity.company_id', $scope->company->id)
            ->leftJoin('users AS actors', 'actors.id', '=', 'activity.actor_id')
            ->selectRaw("'event-' || activity.id AS id, activity.action, activity.subject_type, activity.subject_id, activity.created_at, actors.name AS actor");

        $applicationRead = $scope->can(CompanyAccess::APPLICATIONS_VIEW);
        $visibleOffers = $scope->can(CompanyAccess::OFFERS_VIEW)
            ? DB::table('recruitment_offers')->where('company_id', $scope->company->id)->select('id')
                ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select('id'))
            : null;
        $activity->where(fn (Builder $query) => $query->where('activity.subject_type', '!=', 'offer')
            ->when($visibleOffers, fn (Builder $query) => $query->orWhere(fn (Builder $offers) => $offers
                ->where('activity.subject_type', 'offer')->whereIn('activity.subject_id', $visibleOffers))));

        if (! $scope->can(CompanyAccess::TEAM_MANAGE)) {
            $activity->where(function (Builder $query) use ($scope, $applicationRead, $visibleOffers) {
                $query->where('activity.actor_id', $scope->actor->id);
                if ($applicationRead) {
                    $query->orWhere(fn (Builder $response) => $response->where('activity.action', 'interview.responded')
                        ->whereIn('activity.subject_id', DB::table('recruitment_interviews')->where('company_id', $scope->company->id)
                            ->whereIn('application_id', $scope->applications()->select('id'))
                            ->select('recruitment_interviews.id')));
                }
                if ($visibleOffers) {
                    $query->orWhere(fn (Builder $response) => $response->where('activity.subject_type', 'offer')
                        ->whereIn('activity.action', ['offer.accepted', 'offer.declined']));
                }
            });
        }

        if ($applicationRead) {
            $activity->unionAll(ApplicationQuery::withCases($scope)->whereNull('applications.withdrawn_at')
                ->join('users AS candidates', 'candidates.id', '=', 'applications.user_id')
                ->select([])->selectRaw("'application-' || applications.id AS id, 'application.received' AS action, 'application' AS subject_type, applications.id AS subject_id, applications.created_at, candidates.name AS actor")
                ->toBase());
        }
        if ($scope->can(CompanyAccess::TASKS_MANAGE)) {
            $activity->unionAll(DB::table('recruitment_tasks')->where('company_id', $scope->company->id)
                ->where('assigned_to', $scope->actor->id)->where('due_at', '<=', now())->where('status', '!=', 'done')
                ->when(CompanyAccess::isAssignedOnly($scope->actor, $scope->company), fn (Builder $query) => $query
                    ->whereIn('job_id', $scope->jobs(CompanyAccess::TASKS_MANAGE)->select('id')))
                ->selectRaw("'task-' || recruitment_tasks.id AS id, 'task.due' AS action, 'task' AS subject_type, recruitment_tasks.id AS subject_id, recruitment_tasks.due_at AS created_at, NULL AS actor"));
        }

        return DB::query()->fromSub($activity, 'feed')->leftJoin('recruitment_notification_reads as reads', function ($join) use ($scope) {
            $join->on('reads.notification_key', '=', 'feed.id')
                ->where('reads.user_id', $scope->actor->id)->where('reads.company_id', $scope->company->id);
        })->select(['feed.*', 'reads.read_at']);
    }
}
