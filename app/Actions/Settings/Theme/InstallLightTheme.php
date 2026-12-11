<?php

namespace App\Actions\Settings\Theme;

use App\Models\Settings\Theme;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class InstallLightTheme
{
    public function handle(): void
    {
        DB::transaction(function (): void {
            $tokens = ThemePalette::resolve()->storage();
            $now = now();
            Theme::query()->insertOrIgnore([
                'code' => Theme::LIGHT,
                'revision' => Theme::INITIAL_REVISION,
                'draft_tokens' => json_encode($tokens, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Theme::query()->where('code', Theme::LIGHT)->whereDoesntHave('publications')->first()?->publications()->create([
                'tokens' => $tokens,
                'published_at' => $now,
            ]);
        }, 3);
    }
}
