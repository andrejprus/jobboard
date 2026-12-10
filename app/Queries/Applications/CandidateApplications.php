<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Models\Messaging\Conversation;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Queries\Interviews\InterviewQuery;
use App\Services\Applications\ApplicationDocuments;
use App\Services\Applications\Applications;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class CandidateApplications
{
    private const RELATIONS = ['job:id,company_id,title,slug,location,status,is_draft,moderation_status,archived_at,paused_at,expires_at,closed_at', 'job.company:id,name'];

    public function __construct(private InterviewQuery $interviews) {}

    /** @return LengthAwarePaginator<int, Application> */
    public function page(User $candidate, ?int $job, int $pageNumber): LengthAwarePaginator
    {
        $page = $candidate->applications()->with(self::RELATIONS)
            ->when($job !== null, fn ($applications) => $applications->where('job_id', $job))
            ->latest()->orderByDesc('id')->paginate(20, page: $pageNumber);
        self::prepare($page->getCollection());

        return $page;
    }

    public function detail(User $candidate, int $id): Application
    {
        $application = $candidate->applications()->with(self::RELATIONS)->findOrFail($id);
        self::prepare(new Collection([$application]));
        $application->setRelation('candidate_interviews', $application->job
            ? $this->interviews->candidateApplicationPreview($candidate, $id, $application->job->company_id)
            : collect());

        return $application;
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
            $status = Applications::publicStatus($application);
            $timeline = Applications::candidateTimeline($application, $status);
            $application->setAttribute('api_status', $status->value);
            $application->setAttribute('api_public_status', Applications::candidateStatus($application, $status)->value);
            $application->setAttribute('api_updated_at', end($timeline)['created_at'] ?? null);
            $application->setAttribute('api_job_available', $application->job?->isPubliclyVisible() ?? false);
            $application->setAttribute('api_can_withdraw', Applications::canWithdraw($application, $status));
            $application->setAttribute('api_has_resume', ApplicationDocuments::isResumePath((string) $application->resume_path));
            $application->setRelation('candidate_timeline', collect($timeline));
            $application->setRelation('sent_version', $versions->get($application->resume_version_id));
            $application->setRelation('participant_conversations', $conversations->get($application->user_id.':'.$application->job_id, collect()));
        }
    }
}
