<?php

namespace App\Actions\Applications;

use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class AddApplicationNote
{
    public function handle(RecruitmentScope $scope, int $application, string $body): int
    {
        return DB::table('recruitment_notes')->insertGetId([
            'application_id' => $application, 'author_id' => $scope->actor->id, 'body' => $body, 'created_at' => now(),
        ]);
    }
}
