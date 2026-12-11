<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Models\Notifications\RecruitmentNotificationRead;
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
            $readAt = now();
            $rows = $this->feed->unreadRecruitmentEntries($audience)
                ->map(static fn (array $entry): array => [
                    'user_id' => $audience->actor->id, 'company_id' => $audience->company->id,
                    'notification_key' => $entry['source']->key($entry['source_id']), 'read_at' => $readAt,
                    'source' => $entry['source']->value, 'source_id' => $entry['source_id'],
                ]);

            foreach ($rows->chunk(150) as $batch) {
                RecruitmentNotificationRead::query()->insertOrIgnore($batch->values()->all());
            }
            $this->personal->run($audience->actor, $audience->company->id);
        }, attempts: 3);
    }
}
