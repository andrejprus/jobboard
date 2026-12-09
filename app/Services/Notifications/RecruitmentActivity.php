<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;

final class RecruitmentActivity
{
    public static function record(int $company, int $actor, string $action, string $type, int $subject, array $details = []): void
    {
        DB::table('recruitment_activities')->insert([
            'company_id' => $company,
            'actor_id' => $actor,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $subject,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
