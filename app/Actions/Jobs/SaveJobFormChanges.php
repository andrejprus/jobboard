<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobFormIntent;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Jobs\CommitJobDraft;

final readonly class SaveJobFormChanges
{
    public function __construct(private CommitJobDraft $drafts) {}

    public function handle(Company $company, User $actor, int $draft, int $revision): array
    {
        return $this->drafts->commit($company, $actor, $draft, $revision, JobFormIntent::Save);
    }
}
