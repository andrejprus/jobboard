<?php

namespace App\Queries\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class RecruitmentNotificationFeed
{
    /** @return array{LengthAwarePaginator, int} */
    public function paginate(RecruitmentNotificationAudience $audience, int $page): array
    {
        $entries = $this->feed($audience);
        $unread = (clone $entries)->whereNull(DB::raw('COALESCE(notices.read_at, reads.read_at)'))->count();

        return [$entries->latest('feed.created_at')->orderByDesc('feed.id')->paginate(30, page: $page), $unread];
    }

    /** @return array{CursorPaginator, int} */
    public function cursor(RecruitmentNotificationAudience $audience, int $limit, ?string $cursor): array
    {
        $entries = $this->feed($audience);
        $unread = (clone $entries)->whereNull(DB::raw('COALESCE(notices.read_at, reads.read_at)'))->count();

        return [$entries->latest('feed.created_at')->orderByDesc('feed.id')->cursorPaginate($limit, cursor: $cursor), $unread];
    }

    public function contains(RecruitmentNotificationAudience $audience, string $notification): bool
    {
        return $this->feed($audience)->where('feed.id', $notification)->exists();
    }

    private function feed(RecruitmentNotificationAudience $audience): Builder
    {
        $activity = DB::table('recruitment_activities as activity')->where('activity.company_id', $audience->company->id)
            ->leftJoin('users AS actors', 'actors.id', '=', 'activity.actor_id')
            ->selectRaw("'event-' || activity.id AS id, activity.action, activity.subject_type, activity.subject_id, activity.created_at, actors.name AS actor");

        $applications = $audience->visibleApplications;
        $visibleOffers = $audience->applicationsWithVisibleOffers !== null
            ? DB::table('recruitment_offers')->where('company_id', $audience->company->id)->select('id')
                ->whereIn('application_id', (clone $audience->applicationsWithVisibleOffers)->select('applications.id'))
            : null;
        $activity->where(fn (Builder $query) => $query->where('activity.subject_type', '!=', 'offer')
            ->when($visibleOffers, fn (Builder $query) => $query->orWhere(fn (Builder $offers) => $offers
                ->where('activity.subject_type', 'offer')->whereIn('activity.subject_id', $visibleOffers))));

        if (! $audience->canManageTeam) {
            $activity->where(function (Builder $query) use ($audience, $applications, $visibleOffers) {
                $query->where('activity.actor_id', $audience->actor->id);
                if ($applications) {
                    $query->orWhere(fn (Builder $response) => $response->where('activity.action', 'interview.responded')
                        ->whereIn('activity.subject_id', DB::table('recruitment_interviews')->where('company_id', $audience->company->id)
                            ->whereIn('application_id', (clone $applications)->select('applications.id'))
                            ->select('recruitment_interviews.id')));
                }
                if ($visibleOffers) {
                    $query->orWhere(fn (Builder $response) => $response->where('activity.subject_type', 'offer')
                        ->whereIn('activity.action', ['offer.accepted', 'offer.declined']));
                }
            });
        }

        if ($applications) {
            $activity->unionAll((clone $applications)->whereNull('applications.withdrawn_at')
                ->join('users AS candidates', 'candidates.id', '=', 'applications.user_id')
                ->select([])->selectRaw("'application-' || applications.id AS id, 'application.received' AS action, 'application' AS subject_type, applications.id AS subject_id, applications.created_at, candidates.name AS actor")
                ->toBase());
        }
        if ($audience->canManageTasks) {
            $activity->unionAll(DB::table('recruitment_tasks')->where('company_id', $audience->company->id)
                ->where('assigned_to', $audience->actor->id)->where('due_at', '<=', now())->where('status', '!=', 'done')
                ->when($audience->assignedTaskJobs !== null, fn (Builder $query) => $query
                    ->whereIn('job_id', (clone $audience->assignedTaskJobs)->select('id')))
                ->selectRaw("'task-' || recruitment_tasks.id AS id, 'task.due' AS action, 'task' AS subject_type, recruitment_tasks.id AS subject_id, recruitment_tasks.due_at AS created_at, NULL AS actor"));
        }
        $activity->unionAll(DB::table('cabinet_notifications')->where('user_id', $audience->actor->id)
            ->selectRaw("'notice-' || id AS id, 'platform.notification' AS action, 'notification' AS subject_type, id AS subject_id, created_at, NULL AS actor"));

        return DB::query()->fromSub($activity, 'feed')
            ->leftJoin('recruitment_notification_reads as reads', function ($join) use ($audience) {
                $join->on('reads.notification_key', '=', 'feed.id')
                    ->where('reads.user_id', $audience->actor->id)->where('reads.company_id', $audience->company->id);
            })
            ->leftJoin('cabinet_notifications as notices', function ($join) use ($audience) {
                $join->on('notices.id', '=', 'feed.subject_id')
                    ->where('feed.subject_type', 'notification')->where('notices.user_id', $audience->actor->id);
            })
            ->select(['feed.*', 'notices.title', 'notices.message', 'notices.message_document'])
            ->selectRaw('COALESCE(notices.read_at, reads.read_at) AS read_at');
    }
}
