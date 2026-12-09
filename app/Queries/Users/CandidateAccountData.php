<?php

namespace App\Queries\Users;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Resumes\Resume;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use App\Queries\Applications\CandidateApplications;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Traversable;

final class CandidateAccountData
{
    public function forCandidate(User $user): array
    {
        $applications = $user->applications()->with('job.company')->get();
        CandidateApplications::prepare($applications);
        $offers = RecruitmentOffer::query()
            ->whereIn('application_id', $user->applications()->select('applications.id'))
            ->whereNotNull('sent_at')->orderBy('id')->get();

        return [
            'account' => $user,
            'profile' => Profile::query()->where('user_id', $user->id)->value('data') ?? [],
            'skills' => $user->skills()->pluck('skills.name'),
            'profile_entries' => ProfileEntry::query()->where('user_id', $user->id)->get(),
            'resumes' => Resume::query()->where('user_id', $user->id)->with(['versions', 'grants.company:id,name'])->get(),
            'applications' => $applications,
            'job_offers' => $offers,
            'favorite_job_ids' => DB::table('candidate_favorites')->where('user_id', $user->id)->pluck('job_id'),
            'saved_searches' => SavedSearch::query()->where('user_id', $user->id)->get(),
            'privacy' => CandidatePrivacy::read($user),
            'notifications' => $this->streamRows(
                DB::table('cabinet_notifications')->where('user_id', $user->id),
                ['title', 'message', 'read_at', 'created_at'],
            ),
            'messages_sent' => $this->streamRows(
                DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                    ->where('conversations.seeker_id', $user->id)->where('messages.sender_id', $user->id),
                ['messages.conversation_id', 'messages.content', 'messages.created_at'],
                'messages.id',
            ),
            'recorded_activity' => $this->streamRows(
                DB::table('candidate_activity_events')->where('user_id', $user->id),
                ['company_id', 'kind', 'subject_id', 'created_at'],
            ),
        ];
    }

    private function streamRows(Builder $records, array $fields, string $key = 'id'): Traversable
    {
        return $records->select([...$fields, $key])
            ->lazyById(200, $key, 'id')
            ->map(static fn (object $row) => Arr::except((array) $row, 'id'))
            ->getIterator();
    }
}
