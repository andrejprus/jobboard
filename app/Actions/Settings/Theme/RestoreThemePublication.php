<?php

namespace App\Actions\Settings\Theme;

use App\Models\Settings\ThemePublication;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Support\Settings\Theme\ThemeContrast;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class RestoreThemePublication
{
    public function __construct(
        private readonly AdvanceThemeRevision $revisions,
        private readonly ThemeContrast $contrast,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, int $revision, int $publicationId): ThemePublication
    {
        return DB::transaction(function () use ($actor, $revision, $publicationId): ThemePublication {
            $theme = $this->revisions->handle($revision);
            $previous = $theme->publications()->findOrFail($publicationId);
            $palette = ThemePalette::resolve($previous->tokens);
            $this->contrast->validate($palette);
            $theme->update(['draft_tokens' => $palette->storage()]);

            $publication = $theme->publications()->create([
                'tokens' => $palette->storage(),
                'published_at' => now(),
                'publisher_id' => $actor->getKey(),
                'restored_from_id' => $previous->getKey(),
            ]);
            $this->audit->record('platform.theme_restored', $publication, [
                'revision' => $theme->revision,
                'restored_from_id' => $previous->getKey(),
            ]);

            return $publication;
        }, 3);
    }
}
