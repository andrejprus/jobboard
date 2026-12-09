<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Support\Admin\ManagedLanguage;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function update(Request $request, string $slug, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string|max:20000',
            'published' => 'required|boolean',
        ]);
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

    public function publicShow(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['locale' => 'sometimes|string|regex:/^'.ManagedLanguage::CODE.'$/']);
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
