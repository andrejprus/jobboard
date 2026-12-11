<?php

namespace App\Actions\Seo\Admin;

use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\Indexing\IndexingOutbox;

final readonly class ProcessSeoIndexingBatch
{
    public function __construct(private SeoPolicy $policy, private IndexingOutbox $outbox) {}

    public function __invoke(User $actor, int $limit): array
    {
        abort_unless($this->policy->manage($actor), 403);

        return $this->outbox->process($limit);
    }
}
