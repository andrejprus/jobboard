<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Support\Admin\ManagedLanguage;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LanguageController
{
    public function index(ManagedLanguage $languages): JsonResponse
    {
        $rows = DB::table('managed_languages')->orderByDesc('is_default')->orderBy('code')->get();

        return response()->json(['data' => $rows->map($languages->coverage(...))]);
    }

    public function update(Request $request, ManagedLanguage $languages, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'active' => 'required|boolean',
            'is_default' => 'sometimes|boolean',
        ]);
        $language = DB::transaction(function () use ($data, $locale, $audit) {
            $existing = DB::table('managed_languages')->where('code', $locale)->first();
            $default = (bool) ($data['is_default'] ?? $existing?->is_default ?? false);
            if (($existing?->is_default && ! $default) || ($default && ! $data['active'])) {
                throw ValidationException::withMessages(['is_default' => ['Choose an active replacement for the default language first.']]);
            }

            if ($default) {
                DB::table('managed_languages')->where('code', '!=', $locale)->where('is_default', true)
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            DB::table('managed_languages')->upsert([[
                'code' => $locale, 'name' => $data['name'], 'active' => (bool) $data['active'],
                'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
            ]], ['code'], ['name', 'active', 'is_default', 'updated_at']);

            $audit->record('language.saved', null, ['locale' => $locale, 'active' => (bool) $data['active'], 'is_default' => $default]);

            return DB::table('managed_languages')->where('code', $locale)->first();
        }, 3);

        return response()->json(['data' => $languages->coverage($language)]);
    }

    public function show(Request $request, ManagedLanguage $languages, string $locale): JsonResponse
    {
        $data = $request->validate(['version' => 'sometimes|integer|min:1']);
        abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

        $version = $languages->latest($locale, isset($data['version']) ? (int) $data['version'] : null);
        abort_if(isset($data['version']) && $version === null, 404);

        return response()->json(['data' => [
            'locale' => $locale, 'version' => $version?->version ?? 0,
            'entries' => (object) $languages->entries($version),
            'versions' => DB::table('translation_versions')->where('locale', $locale)->latest('version')
                ->limit(100)->get(['version', 'actor_id', 'created_at']),
        ]]);
    }

    public function import(Request $request, ManagedLanguage $languages, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'entries' => 'present|array|max:2000',
            'entries.*' => 'required|string|max:2000',
        ]);

        foreach (array_keys($data['entries']) as $key) {
            if (! preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+$/', (string) $key) || strlen((string) $key) > 160) {
                throw ValidationException::withMessages(['entries' => ['Use dotted translation keys.']]);
            }
        }

        DB::transaction(function () use ($request, $data, $locale, $audit, $languages) {
            abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

            $version = ($languages->latest($locale)?->version ?? 0) + 1;
            DB::table('translation_versions')->insert([
                'locale' => $locale, 'version' => $version,
                'entries' => json_encode((object) $data['entries'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'actor_id' => $request->user()->id, 'created_at' => now(),
            ]);
            $audit->record('language.imported', null, ['locale' => $locale, 'version' => $version, 'key_count' => count($data['entries'])]);
        }, 3);

        return $this->show($request, $languages, $locale);
    }

    public function publicLanguages(): JsonResponse
    {
        return response()->json(['data' => DB::table('managed_languages')->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->get(['code', 'name', 'is_default'])]);
    }

    public function publicTranslations(ManagedLanguage $languages, string $locale): JsonResponse
    {
        abort_unless(DB::table('managed_languages')->where('code', $locale)->where('active', true)->exists(), 404);
        $version = $languages->latest($locale);

        return response()->json(['data' => [
            'locale' => $locale, 'version' => $version?->version ?? 0, 'entries' => (object) $languages->entries($version),
        ]]);
    }
}
