<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Queries\Notifications\RecruitmentNotificationFeed;
use Illuminate\Support\Facades\DB;

final readonly class ReadRecruitmentNotification
{
    public function __construct(private RecruitmentNotificationFeed $feed) {}

    public function run(RecruitmentNotificationAudience $audience, string $notification): void
    {
        abort_unless($this->feed->contains($audience, $notification), 404);

        DB::table('recruitment_notification_reads')->insertOrIgnore([
            'user_id' => $audience->actor->id,
            'company_id' => $audience->company->id,
            'notification_key' => $notification,
            'read_at' => now(),
        ]);
    }
}
