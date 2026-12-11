<?php

namespace Database\Seeders;

use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class RegistrationTermsSeeder extends Seeder
{
    public function run(): void
    {
        $translations = require database_path('data/content/registration-terms.php');

        DB::transaction(function () use ($translations): void {
            if (EditorialPublication::query()->where('slug', 'terms')->exists()
                || PlatformContentRevision::query()->where('slug', 'terms')->exists()) {
                return;
            }

            $locales = ManagedLocale::query()->whereIn('code', array_keys($translations))->pluck('code');
            $publishedAt = now();

            foreach ($locales as $locale) {
                [$title, $body] = $translations[$locale];
                $content = [
                    'slug' => 'terms', 'locale' => $locale, 'title' => $title, 'body' => $body,
                    'created_at' => $publishedAt, 'published_at' => $publishedAt,
                ];
                EditorialPublication::query()->insert([...$content, 'updated_at' => $publishedAt]);
                PlatformContentRevision::query()->insert([
                    ...$content, 'version' => 1, 'status' => TranslationStatus::Published->value,
                ]);
            }
        }, attempts: 5);
    }
}
