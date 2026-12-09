<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\SavePlatformContentRequest;
use App\Http\Requests\Admin\ShowPlatformContentRequest;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class ContentController
{
    public function index(): JsonResponse
    {
        $entries = DB::table('platform_content')->orderBy('slug')->orderBy('locale')->paginate(20);

        return response()->json(['data' => $entries->items(), 'meta' => [
            'current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total(),
        ]]);
    }

    public function update(SavePlatformContentRequest $request, string $slug, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

        $entry = DB::transaction(function () use ($data, $slug, $locale, $audit) {
            DB::table('platform_content')->upsert([[
                'slug' => $slug, 'locale' => $locale, 'title' => $data['title'], 'body' => $data['body'],
                'published_at' => $data['published'] ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]], ['slug', 'locale'], ['title', 'body', 'published_at', 'updated_at']);
            $audit->record('content.saved', null, ['slug' => $slug, 'locale' => $locale, 'published' => $data['published']]);

            return DB::table('platform_content')->where(['slug' => $slug, 'locale' => $locale])->first();
        }, 3);

        return response()->json(['data' => $entry]);
    }

    public function publicShow(ShowPlatformContentRequest $request, string $slug): JsonResponse
    {
        $data = $request->validated();
        $default = DB::table('managed_languages')->where('is_default', true)->value('code');
        $locale = $data['locale'] ?? $default;
        $content = DB::table('platform_content')
            ->join('managed_languages', 'managed_languages.code', '=', 'platform_content.locale')
            ->where('managed_languages.active', true)->whereNotNull('published_at')
            ->where('slug', $slug)->whereIn('locale', [$locale, $default])
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->first(['slug', 'locale', 'title', 'body']);
        abort_if($content === null, 404);

        return response()->json(['data' => $content]);
    }
}
