<?php

namespace App\Queries\ContentManagement;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PlatformContent
{
    /** @return LengthAwarePaginator<int, stdClass> */
    public function paginate(int $page): LengthAwarePaginator
    {
        return DB::table('platform_content')->orderBy('slug')->orderBy('locale')->paginate(20, page: $page);
    }

    public function published(string $slug, ?string $locale): stdClass
    {
        $default = DB::table('managed_languages')->where('is_default', true)->value('code');
        $locale ??= $default;
        $content = DB::table('platform_content')
            ->join('managed_languages', 'managed_languages.code', '=', 'platform_content.locale')
            ->where('managed_languages.active', true)->whereNotNull('published_at')
            ->where('slug', $slug)->whereIn('locale', [$locale, $default])
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->first(['slug', 'locale', 'title', 'body', 'body_document']);
        abort_if($content === null, 404);

        return $content;
    }
}
