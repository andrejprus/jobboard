<?php

namespace App\Services\Notifications;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Companies\Company;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

final class CandidateActivity
{
    public static function record(User $candidate, CandidateActivityKind $kind, ?User $actor = null, ?Company $company = null, ?int $subjectId = null): void
    {
        CandidateActivityEvent::query()->create([
            'user_id' => $candidate->id,
            'company_id' => $company?->id,
            'actor_id' => $actor?->id,
            'kind' => $kind->value,
            'subject_id' => $subjectId,
            'created_at' => now(),
        ]);
    }

    /** @param Collection<int, Resume> $resumes */
    public static function attachResumeHistory(User $candidate, Collection $resumes): void
    {
        $versions = new Collection($resumes->flatMap(fn (Resume $resume) => $resume->versions)->all());
        if ($versions->isEmpty()) {
            return;
        }

        $versions->loadCount([
            'resumeAccessEvents as access_history_sum_downloads' => fn (Builder|Relation $events) => $events
                ->where('user_id', $candidate->id)->where('kind', CandidateActivityKind::ResumeDownload),
            'resumeAccessEvents as access_history_sum_views' => fn (Builder|Relation $events) => $events
                ->where('user_id', $candidate->id)->where('kind', CandidateActivityKind::ResumeView),
        ])->load(['resumeAccessEvents' => fn (HasMany $events) => $events->where('user_id', $candidate->id)
            ->select('id', 'subject_id', 'created_at', 'kind')
            ->withAggregate('company as name', 'name')->latest('id')->limit(20)]);

        foreach ($versions as $version) {
            $version->access_history = $version->resumeAccessEvents->map(fn (CandidateActivityEvent $event) => [
                'company' => $event->name,
                'kind' => $event->kind,
                'created_at' => Carbon::parse($event->created_at, 'UTC')->toIso8601String(),
            ])->values()->all();
            $version->unsetRelation('resumeAccessEvents');
        }
    }

    /** @return Builder<CandidateActivityEvent> */
    public static function resumeEvents(User $candidate): Builder
    {
        return CandidateActivityEvent::query()->where('user_id', $candidate->id)
            ->whereIn('kind', CandidateActivityKind::resumeAccess());
    }

    public static function stats(User $candidate): array
    {
        $counts = User::query()->select('id')->whereKey($candidate->id)->withCount([
            'candidateActivityEvents as profile_views' => fn (Builder $events) => self::firstDistinctEvent($events,
                CandidateActivityKind::ProfileView, 'actor_id', 'fromSameActor'),
            'candidateActivityEvents as resume_views' => fn (Builder $events) => $events->where('kind', CandidateActivityKind::ResumeView),
            'candidateActivityEvents as resume_downloads' => fn (Builder $events) => $events->where('kind', CandidateActivityKind::ResumeDownload),
            'candidateActivityEvents as companies_invited' => fn (Builder $events) => self::firstDistinctEvent($events,
                CandidateActivityKind::ApplicationInvite, 'company_id', 'fromSameCompany'),
        ])->firstOrFail();

        return [
            'profile_views' => (int) $counts->profile_views,
            'resume_views' => (int) $counts->resume_views,
            'resume_downloads' => (int) $counts->resume_downloads,
            'companies_invited' => (int) $counts->companies_invited,
        ];
    }

    /** @param Builder<CandidateActivityEvent> $events */
    private static function firstDistinctEvent(Builder $events, CandidateActivityKind $kind, string $key, string $relation): void
    {
        $event = $events->getModel();
        $events->where('kind', $kind)->whereNotNull($key)
            ->whereDoesntHave($relation, fn (Builder $earlier) => $earlier->where('kind', $kind)
                ->whereColumn($earlier->getModel()->qualifyColumn('user_id'), $event->qualifyColumn('user_id'))
                ->whereColumn($earlier->getModel()->getQualifiedKeyName(), '<', $event->getQualifiedKeyName()));
    }
}
