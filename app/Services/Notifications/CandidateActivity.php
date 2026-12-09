<?php

namespace App\Services\Notifications;

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Collection;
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

        $events = DB::table('candidate_activity_events as event')
            ->leftJoin('companies as company', 'company.id', '=', 'event.company_id')
            ->where('event.user_id', $candidate->id)->whereIn('event.kind', ['resume_download', 'resume_view'])
            ->whereIn('event.subject_id', $versions->pluck('id'))
            ->select(['event.subject_id', 'event.created_at', 'event.kind', 'company.name'])
            ->selectRaw("SUM(CASE WHEN event.kind = 'resume_download' THEN 1 ELSE 0 END) OVER (PARTITION BY subject_id) AS downloads")
            ->selectRaw("SUM(CASE WHEN event.kind = 'resume_view' THEN 1 ELSE 0 END) OVER (PARTITION BY subject_id) AS views")
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY subject_id ORDER BY event.id DESC) AS position');

        $history = DB::query()->fromSub($events, 'events')->where('position', '<=', 20)
            ->orderBy('position')->get()->groupBy('subject_id');

        foreach ($versions as $version) {
            $entries = $history->get($version->id, collect());
            $version->downloads = $entries->first()?->downloads ?? 0;
            $version->views = $entries->first()?->views ?? 0;
            $version->access_history = $entries->map(fn ($entry) => [
                'company' => $entry->name,
                'kind' => $entry->kind,
                'created_at' => Carbon::parse($entry->created_at, 'UTC')->toIso8601String(),
            ]);
        }
    }

    public static function stats(User $candidate): array
    {
        $events = DB::table('candidate_activity_events')->where('user_id', $candidate->id);

        return [
            'profile_views' => (clone $events)->where('kind', 'profile_view')->distinct()->count('actor_id'),
            'resume_downloads' => (clone $events)->where('kind', 'resume_download')->count(),
            'companies_invited' => $events->where('kind', 'application_invite')->distinct()->count('company_id'),
        ];
    }
}
