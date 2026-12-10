<?php

namespace App\Services\Notifications;

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CandidateActivity
{
    public static function record(User $candidate, string $kind, ?User $actor = null, ?Company $company = null, ?int $subjectId = null): void
    {
        DB::table('candidate_activity_events')->insert([
            'user_id' => $candidate->id,
            'company_id' => $company?->id,
            'actor_id' => $actor?->id,
            'kind' => $kind,
            'subject_id' => $subjectId,
            'created_at' => now(),
        ]);
    }

    public static function attachResumeHistory(User $candidate, Collection $resumes): void
    {
        $versions = $resumes->flatMap(fn ($resume) => $resume->versions);
        if ($versions->isEmpty()) {
            return;
        }

        $events = self::resumeEvents($candidate)
            ->whereIn('event.subject_id', $versions->pluck('id'))
            ->select(['event.subject_id', 'event.created_at', 'event.kind', 'company.name'])
            ->selectRaw("SUM(CASE WHEN event.kind = 'resume_download' THEN 1 ELSE 0 END) OVER (PARTITION BY subject_id) AS downloads")
            ->selectRaw("SUM(CASE WHEN event.kind = 'resume_view' THEN 1 ELSE 0 END) OVER (PARTITION BY subject_id) AS views")
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY subject_id ORDER BY event.id DESC) AS position');

        $history = DB::query()->fromSub($events, 'events')->where('position', '<=', 20)
            ->orderBy('position')->get()->groupBy('subject_id');

        foreach ($versions as $version) {
            $entries = $history->get($version->id, collect());
            $version->access_history_sum_downloads = $entries->first()?->downloads ?? 0;
            $version->access_history_sum_views = $entries->first()?->views ?? 0;
            $version->access_history = $entries->map(fn ($entry) => [
                'company' => $entry->name,
                'kind' => $entry->kind,
                'created_at' => Carbon::parse($entry->created_at, 'UTC')->toIso8601String(),
            ]);
        }
    }

    public static function resumeEvents(User $candidate): Builder
    {
        return DB::table('candidate_activity_events as event')
            ->leftJoin('companies as company', 'company.id', '=', 'event.company_id')
            ->where('event.user_id', $candidate->id)->whereIn('event.kind', ['resume_download', 'resume_view']);
    }

    public static function stats(User $candidate): array
    {
        $counts = DB::table('candidate_activity_events')->where('user_id', $candidate->id)
            ->selectRaw(<<<'SQL'
                COUNT(DISTINCT CASE WHEN kind = 'profile_view' THEN actor_id END) AS profile_views,
                COUNT(CASE WHEN kind = 'resume_view' THEN 1 END) AS resume_views,
                COUNT(CASE WHEN kind = 'resume_download' THEN 1 END) AS resume_downloads,
                COUNT(DISTINCT CASE WHEN kind = 'application_invite' THEN company_id END) AS companies_invited
                SQL)
            ->first();

        return [
            'profile_views' => (int) $counts->profile_views,
            'resume_views' => (int) $counts->resume_views,
            'resume_downloads' => (int) $counts->resume_downloads,
            'companies_invited' => (int) $counts->companies_invited,
        ];
    }
}
