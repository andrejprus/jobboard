<?php

namespace App\Queries\Candidates;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Applications\Application;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Users\User;
use App\Queries\Applications\CandidateApplications;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Queries\Jobs\JobDiscovery;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\Notifications\CandidateNotificationFeed;
use App\Queries\Resumes\CandidateResumes;
use App\Services\Favorites\FavoriteJobs;
use App\Services\Notifications\CandidateActivity;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class CandidateDashboard
{
    public function __construct(
        private readonly CareerProfile $career,
        private readonly CandidateResumes $resumes,
        private readonly CandidateNotificationFeed $notifications,
        private readonly ConversationInbox $messages,
        private readonly RecruitmentOffers $offers,
    ) {}

    public function __invoke(User $user): array
    {
        $resumes = $this->resumes->dashboardSummary($user);
        $career = $this->career->describe($user, $resumes['has_version']);
        $recommendationsEnabled = CandidatePrivacy::read($user)['recommendations_enabled'];
        $favorites = JobDiscovery::query($user)->whereIn((new JobListing)->qualifyColumn('id'), FavoriteJobs::forUser($user)->select('job_id'));
        $savedSearches = SavedJobSearches::forMatching($user)->latest('id')->limit(4)->get();
        $savedMatches = JobDiscovery::savedMatches($user);
        $recommended = $recommendationsEnabled
            ? JobDiscovery::recommendations($user, $career['profile'], $career['skills']->pluck('id')->all(), enabled: true)
            : null;

        $recommendationJobs = $recommended?->withoutEagerLoads()->latest()->orderByDesc('id')->limit(4)->get() ?? new Collection;
        $favoriteJobs = (clone $favorites)->withoutEagerLoads()->latest()->orderByDesc('id')->limit(4)->get();
        $savedJobs = (clone $savedMatches)->withoutEagerLoads()->limit(4)->get();
        $invitations = CandidateActivityEvent::query()->where('user_id', $user->id)->where('kind', CandidateActivityKind::ApplicationInvite);
        $jobKey = (new JobListing)->getQualifiedKeyName();
        $invitedJobs = JobDiscovery::query($user)->withoutEagerLoads()
            ->whereIn($jobKey, (clone $invitations)->select('subject_id'))
            ->orderByDesc($invitations->whereColumn('subject_id', $jobKey)->select('id')->latest('id')->limit(1))->limit(5)->get();
        (new Collection([...$recommendationJobs, ...$favoriteJobs, ...$savedJobs, ...$invitedJobs]))->load($favorites->getEagerLoads());

        $interview = new RecruitmentInterview;
        $interviews = RecruitmentInterview::query()
            ->whereHas('application', static fn (Builder $applications) => $applications->where('user_id', $user->id)
                ->whereNull('withdrawn_at')->whereHas('job', static fn (Builder $job) => $job
                ->whereColumn('company_id', $interview->qualifyColumn('company_id'))))
            ->where('starts_at', '>=', now())->whereIn('status', ['invited', 'accepted', 'reschedule_requested']);
        $interviewJob = JobListing::query()->whereIn('id', Application::query()
            ->whereColumn((new Application)->getQualifiedKeyName(), $interview->qualifyColumn('application_id'))->select('job_id'));
        $offers = $this->offers->candidateSummaries($user);
        $notifications = $this->notifications->enabled($user);

        return [
            'completion' => $career['completion'],
            'resume_guidance' => $resumes['guidance'],
            'recommendations_enabled' => $recommendationsEnabled,
            'stats' => [
                ...CandidateApplications::counts($user),
                'interviews' => $interviews->count(),
                'unread_messages' => $this->messages->unread($user, null),
                'favorites' => $favorites->count(),
                'recommendations' => $recommended?->reorder()->count() ?? 0,
                'saved_matches' => $savedMatches->reorder()->count(),
                'resumes' => $resumes['count'],
                'open_offers' => (clone $offers)->reorder()->where('status', 'sent')
                    ->where('expires_on', '>=', now()->toDateString())->whereRelation('application', 'withdrawn_at', null)->count(),
                'unread_notifications' => (clone $notifications)->whereNull('read_at')->count(),
                ...CandidateActivity::stats($user),
            ],
            'latest_applications' => CandidateApplications::recent($user),
            'recommendations' => $recommendationJobs,
            'application_invitations' => $invitedJobs,
            'favorites' => $favoriteJobs,
            'saved_matches' => $savedJobs,
            'saved_searches' => $savedSearches,
            'interview_invitations' => $interviews->where('status', 'invited')->has('company')
                ->select(['id', 'starts_at'])->addSelect(['job' => $interviewJob->select('title')->limit(1)])
                ->withAggregate('company as company', 'name')->orderBy('starts_at')->orderBy('id')->limit(5)->get(),
            'latest_offers' => $offers->limit(4)->get(),
            'recent_notifications' => $notifications->orderByDesc('id')->limit(4)->get(['id', 'title', 'read_at', 'created_at']),
        ];
    }
}
