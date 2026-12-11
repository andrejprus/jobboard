<?php

namespace App\Actions\Seo\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Support\Facades\DB;

final readonly class DeleteSeoDocument
{
    public function __construct(private SeoPolicy $policy, private SeoRevisionHistory $history) {}

    public function __invoke(User $actor, string $section, int $id, int $version): void
    {
        abort_unless($this->policy->manage($actor), 403);
        DB::transaction(function () use ($actor, $section, $id, $version): void {
            $document = SeoConfiguration::DOCUMENTS[$section]::query()->lockForUpdate()->findOrFail($id);
            ApiProblem::unless($document->version === $version, 409, 'seo_admin.errors.stale');
            $this->history->record($actor, $section, $document, 'deleted', $this->history->state($document), []);
            $document->delete();
        }, attempts: 3);
    }
}
