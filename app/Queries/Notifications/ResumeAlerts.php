<?php

namespace App\Queries\Notifications;

use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use Illuminate\Pagination\CursorPaginator;

final class ResumeAlerts
{
    /** @return CursorPaginator<int, ResumeAlert> */
    public function paginate(User $actor, int $limit, ?string $cursor): CursorPaginator
    {
        return $actor->resumeAlerts()->whereNull('company_id')->latest()->latest('id')->cursorPaginate($limit, cursor: $cursor);
    }
}
