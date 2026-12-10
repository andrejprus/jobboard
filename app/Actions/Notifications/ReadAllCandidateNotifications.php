<?php

namespace App\Actions\Notifications;

use App\Models\Users\User;
use App\Queries\Notifications\CandidateNotificationFeed;

final readonly class ReadAllCandidateNotifications
{
    public function __construct(private CandidateNotificationFeed $feed) {}

    public function run(User $actor, ?int $companyId = null): void
    {
        $this->feed->enabled($actor, $companyId)->whereNull('read_at')->update(['read_at' => now()]);
    }
}
