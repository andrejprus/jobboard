<?php

namespace App\Actions\Notifications;

use App\Models\Users\User;
use App\Queries\Notifications\CandidateNotificationFeed;

final readonly class ReadCandidateNotification
{
    public function __construct(private CandidateNotificationFeed $feed) {}

    public function run(User $actor, int $id, ?int $companyId = null): void
    {
        $notification = $this->feed->for($actor, $companyId)->where('id', $id);
        abort_unless((clone $notification)->exists(), 404);

        $notification->whereNull('read_at')->update(['read_at' => now()]);
    }
}
