<?php

namespace App\Actions\Seo\Admin;

use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\Indexing\SearchProviderDiagnostics;

final readonly class InspectSearchProviderUrl
{
    public function __construct(private SeoPolicy $policy, private SearchProviderDiagnostics $diagnostics) {}

    public function __invoke(User $actor, string $url, string $locale): array
    {
        abort_unless($this->policy->manage($actor), 403);

        return $this->diagnostics->inspect($url, $locale);
    }
}
