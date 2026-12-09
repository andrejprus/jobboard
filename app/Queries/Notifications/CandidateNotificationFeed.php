<?php

namespace App\Queries\Notifications;

use App\Models\Users\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class CandidateNotificationFeed
{
    /** @return array{LengthAwarePaginator, int} */
    public function paginate(User $actor, int $page): array
    {
        $entries = $this->for($actor);

        return [
            (clone $entries)->orderByDesc('id')->paginate(20, ['id', 'title', 'message', 'read_at', 'created_at'], page: $page),
            $entries->whereNull('read_at')->count(),
        ];
    }

    public function for(User $actor): Builder
    {
        return DB::table('cabinet_notifications')->where('user_id', $actor->id);
    }
}
