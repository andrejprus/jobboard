<?php

namespace App\Queries\Settings\Theme;

use App\Models\Settings\Theme;
use App\Models\Settings\ThemePublication;
use App\Support\Settings\Theme\ThemePalette;

final class ReadPublishedTheme
{
    public function handle(): ThemePalette
    {
        $publication = ThemePublication::query()
            ->where('theme_id', Theme::query()->select('id')->where('code', Theme::LIGHT))
            ->latest('id')
            ->first(['tokens']);

        return ThemePalette::resolve($publication?->tokens ?? []);
    }
}
