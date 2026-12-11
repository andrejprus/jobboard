<?php

namespace App\Queries\Users;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Favorites\CandidateFavorite;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Messaging\Message;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Resumes\Resume;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Queries\Applications\CandidateApplications;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Traversable;

final class CandidateAccountData
{
    private const EXPORT_BATCH = 200;

    public function forCandidate(User $user): array
    {
        $offers = RecruitmentOffer::query()
            ->whereHas('application', fn (Builder $applications) => $applications->where('user_id', $user->id))
            ->whereNotNull('sent_at')->lazyById(self::EXPORT_BATCH)->map(RecruitmentOffers::prepareForDisplay(...));

        return [
            'account' => $user,
            'profile' => Profile::query()->where('user_id', $user->id)->value('data') ?? [],
            'skills' => $user->skills()->pluck((new Skill)->qualifyColumn('name')),
            'profile_entries' => ProfileEntry::query()->where('user_id', $user->id)->lazyById(self::EXPORT_BATCH),
            'resumes' => Resume::query()->where('user_id', $user->id)->with(['versions', 'grants.company:id,name'])->lazyById(self::EXPORT_BATCH),
            'applications' => $this->streamApplications($user),
            'job_offers' => $offers,
            'favorite_job_ids' => CandidateFavorite::query()->where('user_id', $user->id)->select('job_id')
                ->lazyById(self::EXPORT_BATCH, 'job_id')->map(fn (CandidateFavorite $favorite) => $favorite->job_id)->getIterator(),
            'saved_searches' => SavedSearch::query()->where('user_id', $user->id)->lazyById(self::EXPORT_BATCH),
            'privacy' => CandidatePrivacy::read($user),
            'notifications' => $this->streamRows(
                CabinetNotification::query()->where('user_id', $user->id),
                ['title', 'message', 'read_at', 'created_at'],
            ),
            'messages_sent' => $this->streamRows(
                Message::query()->where('sender_id', $user->id)->whereRelation('conversation', 'seeker_id', $user->id),
                ['conversation_id', 'content', 'created_at'],
            ),
            'recorded_activity' => $this->streamRows(
                CandidateActivityEvent::query()->where('user_id', $user->id),
                ['company_id', 'kind', 'subject_id', 'created_at'],
            ),
        ];
    }

    private function streamApplications(User $user): Traversable
    {
        $rows = $user->applications()->with(['job:id,title,slug,location,status,company_id', 'job.company:id,name'])
            ->lazyById(self::EXPORT_BATCH);
        foreach ($rows->chunk(self::EXPORT_BATCH) as $page) {
            $applications = new Collection($page->all());
            CandidateApplications::prepare($applications);
            foreach ($applications as $application) {
                yield $application;
            }
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $records
     * @param  list<string>  $fields
     */
    private function streamRows(Builder $records, array $fields): Traversable
    {
        return $records->select([...$fields, $records->getModel()->getKeyName()])
            ->lazyById(self::EXPORT_BATCH)
            ->map(static fn (Model $row): array => Arr::only($row->getRawOriginal(), $fields))
            ->getIterator();
    }
}
