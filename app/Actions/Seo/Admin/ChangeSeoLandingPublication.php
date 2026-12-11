<?php

namespace App\Actions\Seo\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Seo\SeoLandingPage;
use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Support\Facades\DB;

final readonly class ChangeSeoLandingPublication
{
    public function __construct(private SeoPolicy $policy, private SeoRevisionHistory $history) {}

    public function __invoke(User $actor, int $id, int $version, bool $publish): SeoLandingPage
    {
        abort_unless($this->policy->manage($actor), 403);

        return DB::transaction(function () use ($actor, $id, $version, $publish): SeoLandingPage {
            $landing = SeoLandingPage::query()->lockForUpdate()->findOrFail($id);
            ApiProblem::unless($landing->version === $version, 409, 'seo_admin.errors.stale');
            $before = $this->history->state($landing);
            if ($publish) {
                ApiProblem::unless(
                    mb_strlen(trim($landing->summary)) >= 30 && mb_strlen(trim($landing->body)) >= 100,
                    409,
                    'seo_admin.errors.landing_content',
                );
                if ($landing->approved && $landing->published_at !== null) {
                    return $landing;
                }
                $landing->forceFill([
                    'approved' => true, 'published_at' => now(), 'published_indexable' => $landing->indexable,
                    'published_data' => $landing->only(SeoConfiguration::LANDING_CONTENT),
                ]);
            } else {
                $landing->forceFill([
                    'approved' => false, 'published_at' => null, 'published_indexable' => false, 'published_data' => null,
                ]);
            }
            if ($landing->isDirty()) {
                $landing->version++;
                $landing->save();
                $this->history->record($actor, 'landings', $landing, $publish ? 'published' : 'unpublished',
                    $before, $this->history->state($landing));
            }

            return $landing;
        }, attempts: 3);
    }
}
