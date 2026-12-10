<?php

namespace App\Queries\Notifications;

use App\Models\Users\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class CandidateNotificationFeed
{
    private const COLUMNS = ['id', 'title', 'message', 'message_document', 'read_at', 'created_at'];

    /** @return array{LengthAwarePaginator, int} */
    public function paginate(User $actor, int $page, bool $unreadOnly = false): array
    {
        $entries = $this->orderedEntries($actor, $unreadOnly)->paginate(20, self::COLUMNS, page: $page);

        return [$entries, $unreadOnly ? $entries->total() : $this->unreadCount($actor)];
    }

    /** @return array{CursorPaginator, int} */
    public function cursor(User $actor, int $limit, ?string $cursor, bool $unreadOnly = false): array
    {
        return [
            $this->orderedEntries($actor, $unreadOnly)->cursorPaginate($limit, self::COLUMNS, cursor: $cursor),
            $this->unreadCount($actor),
        ];
    }

    private function orderedEntries(User $actor, bool $unreadOnly): Builder
    {
        return $this->for($actor)->when($unreadOnly, fn (Builder $entries) => $entries->whereNull('read_at'))->orderByDesc('id');
    }

    private function unreadCount(User $actor): int
    {
        return $this->for($actor)->whereNull('read_at')->count();
    }

    public function for(User $actor): Builder
    {
        return DB::table('cabinet_notifications')->where('user_id', $actor->id);
    }
}
