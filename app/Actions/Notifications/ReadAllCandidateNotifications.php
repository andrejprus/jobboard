<?php

namespace App\Actions\Notifications;

use App\Models\Users\User;
use App\Queries\Notifications\CandidateNotificationFeed;

final readonly class ReadAllCandidateNotifications
{
    public function __construct(private CandidateNotificationFeed $feed) {}

    public function run(User $actor): void
    {
        $this->feed->for($actor)->whereNull('read_at')->update(['read_at' => now()]);
    }
}
