<?php

namespace App\Actions\Settings\Theme;

use App\Exceptions\ApiProblem;
use App\Models\Settings\Theme;

final class AdvanceThemeRevision
{
    public function __construct(private readonly InstallLightTheme $installer) {}

    /**
     * Claim the current revision before reading the draft. The caller wraps
     * the claim and the corresponding change in the same transaction.
     */
    public function handle(int $revision): Theme
    {
        $this->installer->handle();

        $theme = Theme::query()->where('code', Theme::LIGHT);
        $advanced = (clone $theme)->where('revision', $revision)->increment('revision');
        if ($advanced !== 1) {
            throw ApiProblem::translated(409, 'platform_theme.conflict', code: 'theme_revision_conflict');
        }

        return $theme->sole();
    }
}
