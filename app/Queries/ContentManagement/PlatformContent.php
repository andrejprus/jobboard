<?php

namespace App\Queries\ContentManagement;

use App\Services\Localization\ManagedLanguage;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PlatformContent
{
    public function __construct(private readonly ManagedLanguage $languages) {}

    /** @return LengthAwarePaginator<int, stdClass> */
    public function paginate(int $page): LengthAwarePaginator
    {
        return DB::table('platform_content')->orderBy('slug')->orderBy('locale')->paginate(20, page: $page);
    }

    public function published(string $slug, ?string $locale): stdClass
    {
        return $this->findPublished($slug, $locale) ?? abort(404);
    }

    public function findPublished(string $slug, ?string $locale): ?stdClass
    {
        $default = DB::table('managed_languages')->where('is_default', true)->value('code');
        $locales = array_reverse($this->languages->fallbacks($locale ?? app()->getLocale(), $default));
        $translations = DB::table('platform_content')
            ->join('managed_languages', 'managed_languages.code', '=', 'platform_content.locale')
            ->where('managed_languages.active', true)->whereNotNull('published_at')
            ->where('slug', $slug)->whereIn('locale', $locales)
            ->get(['slug', 'locale', 'title', 'body', 'body_document', 'platform_content.published_at'])->keyBy('locale');
        foreach ($locales as $code) {
            if ($translations->has($code)) {
                $entry = $translations->get($code);
                if ($slug === 'terms') {
                    $entry->version = hash('sha256', json_encode([
                        $entry->slug, $entry->locale, $entry->title, $entry->body, $entry->body_document, $entry->published_at,
                    ], JSON_THROW_ON_ERROR));
                }

                return $entry;
            }
        }

        return null;
    }
}
