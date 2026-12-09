<?php

namespace App\Queries\Candidates;

use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Queries\Applications\CandidateApplications;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\Jobs\JobDiscovery;
use App\Services\Favorites\FavoriteJobs;
use App\Services\Notifications\CandidateActivity;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Support\Facades\DB;

final class CandidateDashboard
{
    public function __construct(private readonly CareerProfile $career) {}

    public function __invoke(User $user): array
    {
        $career = $this->career->describe($user);
        $applications = $user->applications();
        $latest = $user->applications()->with('job.company')->latest()->orderByDesc('id')->limit(5)->get();
        CandidateApplications::prepare($latest);
        $messages = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.seeker_id', $user->id)->where('messages.sender_id', '!=', $user->id)
            ->whereNull('messages.read_at')->count();
        $favorites = JobDiscovery::query($user)->whereIn('job_listings.id', FavoriteJobs::forUser($user)->select('job_id'));
        $interviews = DB::table('recruitment_interviews')->join('applications', 'applications.id', '=', 'recruitment_interviews.application_id')
            ->where('applications.user_id', $user->id)->whereNull('applications.withdrawn_at')
            ->where('recruitment_interviews.starts_at', '>=', now())
            ->whereIn('recruitment_interviews.status', ['invited', 'accepted', 'reschedule_requested']);
        $recommended = JobDiscovery::recommendations($user);
        $savedMatches = JobDiscovery::savedMatches($user);
        $invitedJobs = JobListing::query()->available()
            ->join('candidate_activity_events as event', 'event.subject_id', '=', 'job_listings.id')
            ->join('companies', 'companies.id', '=', 'job_listings.company_id')
            ->where('event.user_id', $user->id)->where('event.kind', 'application_invite')
            ->latest('event.id')->limit(5)->get(['job_listings.id', 'job_listings.slug', 'job_listings.title', 'companies.name as company']);
        $reviewing = DB::table('recruitment_cases')->join('applications', 'applications.id', '=', 'recruitment_cases.application_id')
            ->where('applications.user_id', $user->id)->whereNull('applications.withdrawn_at')
            ->whereIn('recruitment_cases.public_status', ['viewed', 'reviewed'])->select('applications.id');

        return [
            'completion' => $career['completion'],
            'recommendations_enabled' => CandidatePrivacy::read($user)['recommendations_enabled'],
            'stats' => [
                'applications' => $applications->count(),
                'in_review' => $user->applications()->whereNull('withdrawn_at')->where(function ($query) use ($reviewing) {
                    $query->whereIn('applications.id', $reviewing)->orWhere(function ($legacy) {
                        $legacy->where('applications.status', 'reviewed')
                            ->whereNotIn('applications.id', DB::table('recruitment_cases')->select('application_id'));
                    });
                })->count(),
                'interviews' => $interviews->count(),
                'unread_messages' => $messages,
                'favorites' => (clone $favorites)->count(),
                'recommendations' => (clone $recommended)->reorder()->count(),
                'saved_matches' => (clone $savedMatches)->count(),
                'resumes' => Resume::query()->where('user_id', $user->id)->count(),
                ...CandidateActivity::stats($user),
            ],
            'latest_applications' => $latest,
            'recommendations' => $recommended->latest()->orderByDesc('id')->limit(4)->get(),
            'application_invitations' => $invitedJobs,
            'favorites' => $favorites->latest()->orderByDesc('id')->limit(4)->get(),
            'saved_matches' => $savedMatches->latest()->orderByDesc('id')->limit(4)->get(),
            'interview_invitations' => (clone $interviews)->where('recruitment_interviews.status', 'invited')
                ->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
                ->join('companies', 'companies.id', '=', 'job_listings.company_id')
                ->orderBy('recruitment_interviews.starts_at')->limit(5)
                ->get(['recruitment_interviews.id', 'recruitment_interviews.starts_at', 'recruitment_interviews.timezone', 'job_listings.title as job', 'companies.name as company']),
        ];
    }
}
