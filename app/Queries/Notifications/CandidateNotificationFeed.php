<?php

namespace App\Queries\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Models\Notifications\CabinetNotification;
use App\Models\Users\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateNotificationFeed
{
    private const COLUMNS = ['id', 'title', 'message', 'message_document', 'read_at', 'created_at', 'category', 'related_id'];

    /** @return array{LengthAwarePaginator, int} */
    public function paginate(User $actor, int $page, bool $unreadOnly = false, ?NotificationCategory $category = null): array
    {
        $entries = $this->orderedEntries($actor, $unreadOnly, $category)->paginate(20, self::COLUMNS, page: $page);

        return [$entries, $unreadOnly && $category === null ? $entries->total() : $this->unreadCount($actor)];
    }

    /** @return array{CursorPaginator, int} */
    public function cursor(User $actor, int $limit, ?string $cursor, bool $unreadOnly = false, ?NotificationCategory $category = null): array
    {
        return [
            $this->orderedEntries($actor, $unreadOnly, $category)->cursorPaginate($limit, self::COLUMNS, cursor: $cursor),
            $this->unreadCount($actor),
        ];
    }

    /** @return Builder<CabinetNotification> */
    private function orderedEntries(User $actor, bool $unreadOnly, ?NotificationCategory $category): Builder
    {
        $entries = $this->enabled($actor)->select(self::COLUMNS);
        $entry = $entries->getModel();

        return $entries
            ->withAggregate(['relatedJob as related_slug' => fn (Builder $jobs) => $jobs
                ->where($entry->qualifyColumn('category'), NotificationCategory::Jobs->value)], 'slug')
            ->when($category, fn (Builder $entries) => $entries->where('category', $category->value))
            ->when($unreadOnly, fn (Builder $entries) => $entries->whereNull('read_at'))->orderByDesc('id');
    }

    private function unreadCount(User $actor): int
    {
        return $this->enabled($actor)->whereNull('read_at')->count();
    }

    /** @return Builder<CabinetNotification> */
    public function enabled(User $actor, ?int $companyId = null): Builder
    {
        return $this->for($actor, $companyId)->whereNotIn('category', NotificationPreferences::hidden($actor));
    }

    /** @return Builder<CabinetNotification> */
    public function for(User $actor, ?int $companyId = null): Builder
    {
        return CabinetNotification::query()->where('user_id', $actor->id)
            ->where(fn (Builder $scope) => $scope->whereNull('company_id')
                ->when($companyId !== null, fn (Builder $scope) => $scope->orWhere('company_id', $companyId)));
    }
}
