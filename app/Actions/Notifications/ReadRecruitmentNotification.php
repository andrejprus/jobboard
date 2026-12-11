<?php

namespace App\Actions\Notifications;

use App\Data\Notifications\RecruitmentNotificationAudience;
use App\Enums\Notifications\RecruitmentNotificationSource;
use App\Models\Notifications\RecruitmentNotificationRead;
use App\Queries\Notifications\RecruitmentNotificationFeed;

final readonly class ReadRecruitmentNotification
{
    public function __construct(private RecruitmentNotificationFeed $feed, private ReadCandidateNotification $personal) {}

    public function run(RecruitmentNotificationAudience $audience, string $notification): void
    {
        [$prefix, $value] = explode('-', $notification, 2) + ['', ''];
        $source = RecruitmentNotificationSource::tryFrom($prefix);
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($source === null || $id === false || $source->key($id) !== $notification, 404);

        if ($source === RecruitmentNotificationSource::Notice) {
            $this->personal->run($audience->actor, $id, $audience->company->id);

            return;
        }

        abort_unless($this->feed->contains($audience, $source, $id), 404);

        RecruitmentNotificationRead::query()->insertOrIgnore([
            'user_id' => $audience->actor->id,
            'company_id' => $audience->company->id,
            'notification_key' => $notification,
            'read_at' => now(),
            'source' => $source->value,
            'source_id' => $id,
        ]);
    }
}
