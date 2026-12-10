<?php

namespace App\Queries\Notifications;

use App\Models\Users\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class CandidateNotificationFeed
{
    private const COLUMNS = ['id', 'title', 'message', 'message_document', 'read_at', 'created_at'];

    /** @return array{LengthAwarePaginator, int} */
    public function paginate(User $actor, int $page): array
    {
        $entries = $this->for($actor);

        return [
            (clone $entries)->orderByDesc('id')->paginate(20, self::COLUMNS, page: $page),
            $entries->whereNull('read_at')->count(),
        ];
    }

    /** @return array{CursorPaginator, int} */
    public function cursor(User $actor, int $limit, ?string $cursor): array
    {
        $entries = $this->for($actor);

        return [
            (clone $entries)->orderByDesc('id')->cursorPaginate($limit, self::COLUMNS, cursor: $cursor),
            $entries->whereNull('read_at')->count(),
        ];
    }

    public function for(User $actor): Builder
    {
        return DB::table('cabinet_notifications')->where('user_id', $actor->id);
    }
}
