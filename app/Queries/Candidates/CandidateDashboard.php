<?php

namespace App\Queries\Candidates;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Jobs\JobListing;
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
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
        $favorites = JobDiscovery::query($user)->whereIn('job_listings.id', FavoriteJobs::forUser($user)->select('job_id'));
        $savedMatches = JobDiscovery::savedMatches($user);
        $recommended = $recommendationsEnabled
            ? JobDiscovery::recommendations($user, $career['profile'], $career['skills']->pluck('id')->all(), enabled: true)
            : null;

        $recommendationJobs = $recommended?->withoutEagerLoads()->latest()->orderByDesc('id')->limit(4)->get() ?? new Collection;
        $favoriteJobs = (clone $favorites)->withoutEagerLoads()->latest()->orderByDesc('id')->limit(4)->get();
        $savedJobs = (clone $savedMatches)->withoutEagerLoads()
            ->orderByRaw('COALESCE(job_listings.published_at, job_listings.created_at) DESC')->orderByDesc('id')->limit(4)->get();
        (new Collection([...$recommendationJobs, ...$favoriteJobs, ...$savedJobs]))->load($favorites->getEagerLoads());

        $latest = $user->applications()->with(['job:id,title,slug,location,status,company_id', 'job.company:id,name'])
            ->latest()->orderByDesc('id')->limit(5)->get();
        CandidateApplications::prepare($latest);
        $interviews = DB::table('recruitment_interviews')->join('applications', 'applications.id', '=', 'recruitment_interviews.application_id')
            ->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->whereColumn('recruitment_interviews.company_id', 'job_listings.company_id')
            ->where('applications.user_id', $user->id)->whereNull('applications.withdrawn_at')
            ->where('recruitment_interviews.starts_at', '>=', now())
            ->whereIn('recruitment_interviews.status', ['invited', 'accepted', 'reschedule_requested']);
        $offers = $this->offers->candidateSummaries($user);
        $notifications = $this->notifications->for($user);
        $invitedJobs = JobListing::query()->available()
            ->join('candidate_activity_events as event', 'event.subject_id', '=', 'job_listings.id')
            ->join('companies', 'companies.id', '=', 'job_listings.company_id')
            ->where('event.user_id', $user->id)->where('event.kind', CandidateActivityKind::ApplicationInvite)
            ->groupBy('job_listings.id', 'job_listings.slug', 'job_listings.title', 'companies.name')
            ->orderByRaw('MAX(event.id) DESC')->limit(5)
            ->get(['job_listings.id', 'job_listings.slug', 'job_listings.title', 'companies.name as company']);

        return [
            'completion' => $career['completion'],
            'resume_guidance' => $resumes['guidance'],
            'recommendations_enabled' => $recommendationsEnabled,
            'stats' => [
                ...$this->applicationCounts($user),
                'interviews' => $interviews->count(),
                'unread_messages' => $this->messages->unread($user, null),
                'favorites' => $favorites->count(),
                'recommendations' => $recommended?->reorder()->count() ?? 0,
                'saved_matches' => $savedMatches->count(),
                'resumes' => $resumes['count'],
                'open_offers' => (clone $offers)->reorder()->where('recruitment_offers.status', 'sent')
                    ->where('recruitment_offers.expires_on', '>=', now()->toDateString())->whereNull('applications.withdrawn_at')->count(),
                'unread_notifications' => (clone $notifications)->whereNull('read_at')->count(),
                ...CandidateActivity::stats($user),
            ],
            'latest_applications' => $latest,
            'recommendations' => $recommendationJobs,
            'application_invitations' => $invitedJobs,
            'favorites' => $favoriteJobs,
            'saved_matches' => $savedJobs,
            'interview_invitations' => $interviews->where('recruitment_interviews.status', 'invited')
                ->join('companies', 'companies.id', '=', 'job_listings.company_id')
                ->orderBy('recruitment_interviews.starts_at')->orderBy('recruitment_interviews.id')->limit(5)
                ->get(['recruitment_interviews.id', 'recruitment_interviews.starts_at', 'job_listings.title as job', 'companies.name as company']),
            'latest_offers' => $offers->limit(4)->get(),
            'recent_notifications' => $notifications->orderByDesc('id')->limit(4)->get(['id', 'title', 'read_at', 'created_at']),
        ];
    }

    private function applicationCounts(User $user): array
    {
        $counts = $user->applications()
            ->leftJoin('recruitment_cases', 'recruitment_cases.application_id', '=', 'applications.id')
            ->leftJoin('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->selectRaw(<<<'SQL'
                COUNT(*) AS applications,
                COUNT(CASE WHEN applications.withdrawn_at IS NULL AND job_listings.status != 'closed'
                    AND COALESCE(recruitment_cases.public_status, applications.status) IN ('sent', 'pending', 'viewed', 'reviewed', 'shortlisted', 'interview', 'offer', 'offer_accepted')
                    THEN 1 END) AS active_applications,
                COUNT(CASE WHEN applications.withdrawn_at IS NULL AND job_listings.status != 'closed'
                    AND COALESCE(recruitment_cases.public_status, applications.status) IN ('viewed', 'reviewed', 'shortlisted')
                    THEN 1 END) AS in_review
                SQL)->firstOrFail();

        return [
            'applications' => (int) $counts->applications,
            'active_applications' => (int) $counts->active_applications,
            'in_review' => (int) $counts->in_review,
        ];
    }
}
