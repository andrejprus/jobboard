<?php

namespace App\Services\Notifications;

use App\Models\Notifications\RecruitmentActivity as Activity;

final class RecruitmentActivity
{
    public static function record(int $company, int $actor, string $action, string $type, int $subject, array $details = []): void
    {
        Activity::query()->create([
            'company_id' => $company,
            'actor_id' => $actor,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $subject,
            'details' => $details === [] ? null : $details,
        ]);
    }
}
