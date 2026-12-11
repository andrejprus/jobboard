<?php

namespace App\Actions\Settings\Theme;

use App\Models\Settings\ThemePublication;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Support\Settings\Theme\ThemeContrast;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class PublishTheme
{
    public function __construct(
        private readonly AdvanceThemeRevision $revisions,
        private readonly ThemeContrast $contrast,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, int $revision): ThemePublication
    {
        return DB::transaction(function () use ($actor, $revision): ThemePublication {
            $theme = $this->revisions->handle($revision);
            $palette = ThemePalette::resolve($theme->draft_tokens);
            $this->contrast->validate($palette);

            $publication = $theme->publications()->create([
                'tokens' => $palette->storage(),
                'published_at' => now(),
                'publisher_id' => $actor->getKey(),
            ]);
            $this->audit->record('platform.theme_published', $publication, ['revision' => $theme->revision]);

            return $publication;
        }, 3);
    }
}
