<?php

namespace Database\Seeders;

use App\Models\Seo\SeoTemplate;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Database\Seeder;

final class SeoTemplatesSeeder extends Seeder
{
    private const LOCALES = ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'];

    public function run(): void
    {
        foreach (self::LOCALES as $locale) {
            $title = __('seo.jobs.title', ['title' => '{title}', 'site' => '{title_suffix}'], locale: $locale);
            foreach (SeoConfiguration::TEMPLATE_TYPES as $type) {
                SeoTemplate::query()->firstOrCreate(['type' => $type, 'locale' => $locale], [
                    'data' => ['title' => $title, 'description' => '{description}'],
                ]);
            }
        }
    }
}
