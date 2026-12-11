<?php

namespace App\Actions\Companies;

use App\Models\Seo\SeoRedirect;
use Illuminate\Support\Facades\Schema;

final class RetargetPublicSlug
{
    /** Called inside the same transaction that updates the entity's slug. */
    public function handle(string $previousPath, string $nextPath): void
    {
        if ($previousPath === $nextPath || ! Schema::hasTable((new SeoRedirect)->getTable())) {
            return;
        }
        SeoRedirect::query()->where('source_path', $nextPath)->where('enabled', true)
            ->increment('version', 1, ['enabled' => false]);
        SeoRedirect::query()->where('target_path', $previousPath)->where('source_path', '<>', $nextPath)
            ->increment('version', 1, ['target_path' => $nextPath]);
        $redirect = SeoRedirect::query()->firstOrNew(['source_path' => $previousPath]);
        $redirect->fill(['target_path' => $nextPath, 'status' => 301, 'enabled' => true, 'version' => ($redirect->version ?? 0) + 1])->save();
    }
}
