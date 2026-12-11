<?php

namespace App\Actions\Candidates;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Schema;

final class AccessCandidateContacts
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $candidate, string $justification): array
    {
        $user = User::query()->candidates()->findOrFail($candidate);

        $profile = Schema::hasTable((new Profile)->getTable())
            ? Profile::query()->whereBelongsTo($user)->value('data') ?? []
            : [];

        $this->audit->recordSensitive('candidate.contacts_accessed', $user, $justification);

        return ['email' => $user->email, 'phone' => $profile['phone'] ?? null];
    }
}
