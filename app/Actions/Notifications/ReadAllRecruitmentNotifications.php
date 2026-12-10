<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Queries\Notifications\RecruitmentNotificationFeed;
use Illuminate\Support\Facades\DB;

final readonly class ReadAllRecruitmentNotifications
{
    public function __construct(
        private RecruitmentNotificationFeed $feed,
        private ReadAllCandidateNotifications $personal,
    ) {}

    public function run(RecruitmentNotificationAudience $audience): void
    {
        DB::transaction(function () use ($audience): void {
            $unread = $this->feed->unreadEntries($audience)
                ->where('feed.subject_type', '!=', 'notification')
                ->select([])->selectRaw('?, ?, feed.id, ?', [$audience->actor->id, $audience->company->id, now()]);

            DB::table('recruitment_notification_reads')->insertOrIgnoreUsing(
                ['user_id', 'company_id', 'notification_key', 'read_at'],
                $unread,
            );
            $this->personal->run($audience->actor, $audience->company->id);
        }, attempts: 3);
    }
}
