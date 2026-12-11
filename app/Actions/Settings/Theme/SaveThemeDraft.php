<?php

namespace App\Actions\Settings\Theme;

use App\Services\Audit\AuditLogger;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class SaveThemeDraft
{
    public function __construct(
        private readonly AdvanceThemeRevision $revisions,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{page_heading?: int, section_heading?: int, card_heading?: int, body_text?: int} $typography */
    public function handle(int $revision, ThemePalette $palette, array $typography = []): void
    {
        DB::transaction(function () use ($revision, $palette, $typography): void {
            $theme = $this->revisions->handle($revision);
            $current = ThemePalette::resolve($theme->draft_tokens);
            $next = $palette->withTypography($current->typography->withOverrides($typography));
            $theme->update(['draft_tokens' => $next->storage()]);
            $this->audit->record('platform.theme_draft_saved', $theme, [
                'revision' => $theme->revision,
                'previous_typography' => $current->typography->values(),
                'typography' => $next->typography->values(),
            ]);
        }, 3);
    }
}
