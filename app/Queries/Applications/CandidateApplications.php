<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Models\Messaging\Conversation;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Applications\Applications;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateApplications
{
    /** @return LengthAwarePaginator<int, Application> */
    public function page(User $candidate, ?int $job, int $pageNumber): LengthAwarePaginator
    {
        $page = $candidate->applications()->with('job.company')
            ->when($job !== null, fn ($applications) => $applications->where('job_id', $job))
            ->latest()->orderByDesc('id')->paginate(20, page: $pageNumber);
        self::prepare($page->getCollection());

        return $page;
    }

    public static function prepare(Collection $applications): void
    {
        if ($applications->isEmpty()) {
            return;
        }

        Applications::attachHistory($applications);
        $conversations = Conversation::query()
            ->whereIn('seeker_id', $applications->pluck('user_id')->unique())
            ->whereIn('job_listing_id', $applications->pluck('job_id')->unique())
            ->with('employer:id,name')->latest('updated_at')->get(['id', 'seeker_id', 'job_listing_id', 'employer_id'])
            ->groupBy(fn (Conversation $thread) => $thread->seeker_id.':'.$thread->job_listing_id);
        $versionIds = $applications->pluck('resume_version_id')->filter()->unique()->values()->all();
        $versions = $versionIds === []
            ? collect()
            : ResumeVersion::query()->whereKey($versionIds)->get(['id', 'version', 'original_name'])->keyBy('id');

        foreach ($applications as $application) {
            $application->setRelation('sent_version', $versions->get($application->resume_version_id));
            $application->setRelation('participant_conversations', $conversations->get($application->user_id.':'.$application->job_id, collect()));
        }
    }
}
