<?php

namespace App\Queries\Applications;

use App\Enums\Applications\CandidateApplicationGroup;
use App\Models\Applications\Application;
use App\Models\Messaging\Conversation;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Queries\Interviews\InterviewQuery;
use App\Services\Applications\ApplicationDocuments;
use App\Services\Applications\Applications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class CandidateApplications
{
    private const RELATIONS = ['job:id,company_id,title,slug,location,status,is_draft,moderation_status,archived_at,paused_at,expires_at,closed_at', 'job.company:id,name'];

    public function __construct(private InterviewQuery $interviews) {}

    /** @return LengthAwarePaginator<int, Application> */
    public function page(
        User $candidate,
        ?int $job,
        int $pageNumber,
        ?CandidateApplicationGroup $group = null,
        ?int $applicationId = null,
    ): LengthAwarePaginator {
        $query = $candidate->applications()->getQuery()->with(self::RELATIONS)
            ->when($job !== null, fn (Builder $applications) => $applications->where('applications.job_id', $job));
        if ($applicationId !== null) {
            $query->whereKey($applicationId);
        }
        if ($group !== null) {
            self::joinStatus($query)->whereRaw(self::statusCondition($group), $group->statuses());
        }
        $page = $query->latest('applications.created_at')->orderByDesc('applications.id')
            ->paginate(20, ['applications.*'], page: $pageNumber);
        self::prepare($page->getCollection());

        return $page;
    }

    /** @return Collection<int, Application> */
    public static function recent(User $candidate): Collection
    {
        $applications = $candidate->applications()->with(self::RELATIONS)->latest()->orderByDesc('id')->limit(5)->get();
        self::prepare($applications);

        return $applications;
    }

    /** @return array{applications: int, active_applications: int, in_review: int} */
    public static function counts(User $candidate): array
    {
        $active = CandidateApplicationGroup::Active;
        $inReview = CandidateApplicationGroup::InReview;
        $counts = self::joinStatus($candidate->applications()->getQuery())
            ->selectRaw('COUNT(*) AS applications')
            ->selectRaw('COUNT(CASE WHEN '.self::statusCondition($active).' THEN 1 END) AS active_applications', $active->statuses())
            ->selectRaw('COUNT(CASE WHEN '.self::statusCondition($inReview).' THEN 1 END) AS in_review', $inReview->statuses())
            ->firstOrFail();

        return [
            'applications' => (int) $counts->applications,
            'active_applications' => (int) $counts->active_applications,
            'in_review' => (int) $counts->in_review,
        ];
    }

    /**
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    private static function joinStatus(Builder $query): Builder
    {
        return $query->leftJoin('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->leftJoin('recruitment_cases', fn (JoinClause $case) => $case
                ->on('recruitment_cases.application_id', '=', 'applications.id')
                ->on('recruitment_cases.company_id', '=', 'job_listings.company_id'));
    }

    private static function statusCondition(CandidateApplicationGroup $group): string
    {
        $parameters = implode(', ', array_fill(0, count($group->statuses()), '?'));

        return "applications.withdrawn_at IS NULL AND job_listings.status != 'closed'
            AND COALESCE(recruitment_cases.public_status, applications.status) IN ($parameters)";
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
