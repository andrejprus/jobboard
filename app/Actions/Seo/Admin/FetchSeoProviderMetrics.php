<?php

namespace App\Actions\Seo\Admin;

use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\Indexing\SearchProviderDiagnostics;

final readonly class FetchSeoProviderMetrics
{
    public function __construct(private SeoPolicy $policy, private SearchProviderDiagnostics $diagnostics) {}

    public function __invoke(User $actor): array
    {
        abort_unless($this->policy->manage($actor), 403);

        return $this->diagnostics->fetch();
    }
}
