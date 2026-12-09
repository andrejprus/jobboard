<?php

namespace App\Actions\Candidates;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AccessCandidateContacts
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $candidate, string $justification): array
    {
        $user = User::query()->candidates()->findOrFail($candidate);

        $profile = Schema::hasTable('candidate_profiles')
            ? json_decode(DB::table('candidate_profiles')->where('user_id', $user->id)->value('data') ?? '{}', true, flags: JSON_THROW_ON_ERROR)
            : [];

        $this->audit->recordSensitive('candidate.contacts_accessed', $user, $justification);

        return ['email' => $user->email, 'phone' => $profile['phone'] ?? null];
    }
}
