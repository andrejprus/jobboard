<?php

namespace App\Actions\Users;

use App\Models\Users\User;
use App\Queries\Users\CandidateAccountData;
use App\Queries\Users\PrivacyRequests;

final readonly class ExportCandidateData
{
    public function __construct(private PrivacyRequests $privacy, private CandidateAccountData $account) {}

    public function handle(User $user, int $requestId): array
    {
        abort_unless($this->privacy->approvedExport($user->id, $requestId), 404);

        return $this->account->forCandidate($user);
    }
}
