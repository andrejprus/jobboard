<?php

namespace App\Queries\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\RecruitmentNotificationSource as Source;
use App\Models\Applications\Application;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Notifications\RecruitmentNotificationRead;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;
use stdClass;

final readonly class RecruitmentNotificationFeed
{
    public function __construct(
        private RecruitmentNotificationTimeline $timeline,
        private CandidateNotificationFeed $personal,
    ) {}

    /** @return array{LengthAwarePaginator<int, stdClass>, int} */
    public function paginate(RecruitmentNotificationAudience $audience, int $page, bool $unreadOnly = false, ?NotificationCategory $category = null): array
    {
        $enabled = $this->enabledSources($audience);
        $sources = $this->listingSources($enabled, $audience, $unreadOnly, $category);
        $count = $this->count($sources);
        $perPage = 30;
        $offset = ($page - 1) * $perPage;
        $items = $offset < $count ? $this->timeline->items($sources, $offset, $perPage) : [];
        $entries = new LengthAwarePaginator($this->hydrate($items, $audience), $count, $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
        $unread = $unreadOnly && $category === null ? $count : $this->count($this->unreadSources($enabled, $audience));

        return [$entries, $unread];
    }

    /** @return array{CursorPaginator<int, stdClass>, int} */
    public function cursor(RecruitmentNotificationAudience $audience, int $limit, ?string $cursor, bool $unreadOnly = false, ?NotificationCategory $category = null): array
    {
        $enabled = $this->enabledSources($audience);
        $boundary = $cursor === null ? null : Cursor::fromEncoded($cursor);
        $sources = $this->listingSources($enabled, $audience, $unreadOnly, $category);
        $entries = new CursorPaginator(
            $this->hydrate($this->timeline->items($sources, 0, $limit + 1, $boundary), $audience),
            $limit,
            $boundary,
            ['path' => Paginator::resolveCurrentPath(), 'parameters' => ['feed.created_at', 'feed.id']],
        );

        return [$entries, $this->count($this->unreadSources($enabled, $audience))];
    }

    /** @return LazyCollection<int, array{source: Source, source_id: int}> */
    public function unreadRecruitmentEntries(RecruitmentNotificationAudience $audience): LazyCollection
    {
        $sources = $this->unreadSources($this->enabledSources($audience), $audience);
        unset($sources[Source::Notice->value]);

        return LazyCollection::make(static function () use ($sources) {
            foreach ($sources as $name => $query) {
                $source = Source::from($name);
                $key = $query->getModel()->getKeyName();
                foreach ($query->select($key)->lazyById(150) as $record) {
                    yield ['source' => $source, 'source_id' => (int) $record->getKey()];
                }
            }
        });
    }

    public function contains(RecruitmentNotificationAudience $audience, Source $source, int $id): bool
    {
        $sources = $this->visibleSources($audience);

        return isset($sources[$source->value]) && $sources[$source->value]->whereKey($id)->exists();
    }

    /** @return array<string, Builder<covariant Model>> */
    private function visibleSources(RecruitmentNotificationAudience $audience): array
    {
        $sources = [Source::Activity->value => $this->activity($audience)];
        if ($audience->visibleApplications !== null) {
            $sources[Source::Application->value] = (clone $audience->visibleApplications)->whereNull('withdrawn_at')->has('user');
        }
        if ($audience->canManageTasks) {
            $sources[Source::Task->value] = RecruitmentTask::query()->where('company_id', $audience->company->id)
                ->where('assigned_to', $audience->actor->id)->due()
                ->when($audience->assignedTaskJobs !== null, fn (Builder $tasks) => $tasks
                    ->whereIn('job_id', (clone $audience->assignedTaskJobs)->select((new JobListing)->getQualifiedKeyName())));
        }
        $sources[Source::Notice->value] = $this->personal->for($audience->actor, $audience->company->id);

        return $sources;
    }

    /** @return Builder<RecruitmentActivity> */
    private function activity(RecruitmentNotificationAudience $audience): Builder
    {
        $offers = $audience->applicationsWithVisibleOffers === null ? null : RecruitmentOffer::query()
            ->where('company_id', $audience->company->id)->select('id')
            ->whereIn('application_id', (clone $audience->applicationsWithVisibleOffers)->select((new Application)->getQualifiedKeyName()));
        $activity = RecruitmentActivity::query()->where('company_id', $audience->company->id)
            ->where(fn (Builder $scope) => $scope->where('subject_type', '!=', 'offer')
                ->when($offers !== null, fn (Builder $scope) => $scope->orWhere(fn (Builder $permitted) => $permitted
                    ->where('subject_type', 'offer')->whereIn('subject_id', $offers))));

        if (! $audience->canManageTeam) {
            $activity->where(function (Builder $scope) use ($audience, $offers): void {
                $scope->where('actor_id', $audience->actor->id);
                if ($audience->visibleApplications !== null) {
                    $interviews = RecruitmentInterview::query()->where('company_id', $audience->company->id)->select('id')
                        ->whereIn('application_id', (clone $audience->visibleApplications)->select((new Application)->getQualifiedKeyName()));
                    $scope->orWhere(fn (Builder $response) => $response->where('action', 'interview.responded')
                        ->whereIn('subject_id', $interviews));
                }
                if ($offers !== null) {
                    $scope->orWhere(fn (Builder $response) => $response->where('subject_type', 'offer')
                        ->whereIn('action', ['offer.accepted', 'offer.declined']));
                }
            });
        }

        return $activity;
    }

    /** @return array<string, Builder<covariant Model>> */
    private function enabledSources(RecruitmentNotificationAudience $audience): array
    {
        $hidden = NotificationPreferences::hidden($audience->actor);
        $visible = array_filter(NotificationCategory::cases(), static fn (NotificationCategory $category): bool => ! in_array($category->value, $hidden, true));

        return $this->withCategories($this->visibleSources($audience), $visible);
    }

    /**
     * @param  array<string, Builder<covariant Model>>  $sources
     * @param  array<NotificationCategory>  $categories
     * @return array<string, Builder<covariant Model>>
     */
    private function withCategories(array $sources, array $categories): array
    {
        $subjects = array_keys(array_filter(Source::ACTIVITY_CATEGORIES, static fn (NotificationCategory $category): bool => in_array($category, $categories, true)));
        $allowSystem = in_array(NotificationCategory::System, $categories, true);
        foreach ($sources as $name => $query) {
            $source = Source::from($name);
            $query = clone $query;
            $sources[$name] = match ($source) {
                Source::Activity => $query->where(fn (Builder $category) => $category->whereIn('subject_type', $subjects)
                    ->when($allowSystem, fn (Builder $category) => $category->orWhereNotIn('subject_type', array_keys(Source::ACTIVITY_CATEGORIES)))),
                Source::Notice => $query->whereIn('category', $categories),
                Source::Application => in_array(NotificationCategory::Applications, $categories, true) ? $query : null,
                Source::Task => $allowSystem ? $query : null,
            };
        }

        return array_filter($sources);
    }

    /**
     * @param  array<string, Builder<covariant Model>>  $enabled
     * @return array<string, Builder<covariant Model>>
     */
    private function listingSources(array $enabled, RecruitmentNotificationAudience $audience, bool $unreadOnly, ?NotificationCategory $category): array
    {
        $sources = $unreadOnly ? $this->unreadSources($enabled, $audience) : $enabled;

        return $category === null ? $sources : $this->withCategories($sources, [$category]);
    }

    /**
     * @param  array<string, Builder<covariant Model>>  $enabled
     * @return array<string, Builder<covariant Model>>
     */
    private function unreadSources(array $enabled, RecruitmentNotificationAudience $audience): array
    {
        foreach ($enabled as $source => $query) {
            $query = (clone $query)->whereNotIn($query->getModel()->getKeyName(), $this->reads($audience)
                ->where('source', $source)->whereNotNull('source_id')->select('source_id'));
            if ($source === Source::Notice->value) {
                $query->whereNull('read_at');
            }
            $enabled[$source] = $query;
        }

        return $enabled;
    }

    /** @return Builder<RecruitmentNotificationRead> */
    private function reads(RecruitmentNotificationAudience $audience): Builder
    {
        return RecruitmentNotificationRead::query()->where(['user_id' => $audience->actor->id, 'company_id' => $audience->company->id]);
    }

    /** @param array<string, Builder<covariant Model>> $sources */
    private function count(array $sources): int
    {
        return array_sum(array_map(static fn (Builder $query): int => $query->count(), $sources));
    }

    /**
     * @param  list<stdClass>  $items
     * @return list<stdClass>
     */
    private function hydrate(array $items, RecruitmentNotificationAudience $audience): array
    {
        if ($items === []) {
            return [];
        }

        $reads = $this->reads($audience)->whereIn('notification_key', array_column($items, 'id'))->pluck('read_at', 'notification_key');
        $actorIds = array_values(array_unique(array_filter(array_column($items, 'avatar_actor_id'))));
        $names = $actorIds === [] ? collect() : User::query()->whereKey($actorIds)->pluck('name', 'id');
        foreach ($items as $item) {
            $item->read_at ??= $reads->get($item->id);
            $item->actor = $item->avatar_actor_id === null ? null : $names->get($item->avatar_actor_id);
        }

        return $items;
    }
}
