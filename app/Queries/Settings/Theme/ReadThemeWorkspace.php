<?php

namespace App\Queries\Settings\Theme;

use App\Models\Settings\Theme;
use App\Models\Settings\ThemePublication;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class ReadThemeWorkspace
{
    private const PAGE_SIZE = 12;

    /**
     * @return array{revision: int, palette: ThemePalette, publication: ?ThemePublication, history: list<ThemePublication>, history_page: int, history_has_next: bool}
     */
    public function handle(int $historyPage = 1): array
    {
        return DB::transaction(function () use ($historyPage): array {
            $theme = Theme::query()->where('code', Theme::LIGHT)->first();
            $history = $theme?->publications()->latest('id')->simplePaginate(
                perPage: self::PAGE_SIZE,
                page: $historyPage,
            );

            return [
                'revision' => $theme?->revision ?? Theme::INITIAL_REVISION,
                'palette' => ThemePalette::resolve($theme?->draft_tokens ?? []),
                'publication' => $historyPage === 1 ? $history?->getCollection()->first() : $theme?->publications()->latest('id')->first(),
                'history' => $history?->items() ?? [],
                'history_page' => $historyPage,
                'history_has_next' => $history?->hasMorePages() ?? false,
            ];
        });
    }
}
