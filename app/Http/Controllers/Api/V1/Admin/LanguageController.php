<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\ImportTranslationRequest;
use App\Http\Requests\Admin\SaveManagedLanguageRequest;
use App\Http\Requests\Admin\ShowTranslationVersionRequest;
use App\Support\Admin\ManagedLanguage;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LanguageController
{
    public function index(ManagedLanguage $languages): JsonResponse
    {
        $rows = DB::table('managed_languages')->orderByDesc('is_default')->orderBy('code')->get();

        return response()->json(['data' => $languages->coverages($rows)]);
    }

    public function update(SaveManagedLanguageRequest $request, ManagedLanguage $languages, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $language = DB::transaction(function () use ($data, $locale, $audit) {
            $existing = DB::table('managed_languages')->where('code', $locale)->first();
            $default = (bool) ($data['is_default'] ?? $existing->is_default ?? false);
            if (($existing?->is_default && ! $default) || ($default && ! $data['active'])) {
                throw ValidationException::withMessages(['is_default' => [__('admin_validation.default_language_requires_replacement')]]);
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

    public function show(ShowTranslationVersionRequest $request, ManagedLanguage $languages, string $locale): JsonResponse
    {
        abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

        return $this->translationVersion($languages, $locale, $request->safe()->nullableInteger('version'));
    }

    private function translationVersion(ManagedLanguage $languages, string $locale, ?int $number): JsonResponse
    {
        $version = $languages->latest($locale, $number);
        abort_if($number !== null && $version === null, 404);

        return response()->json(['data' => [
            'locale' => $locale, 'version' => $version->version ?? 0,
            'entries' => (object) $languages->entries($version),
            'versions' => DB::table('translation_versions')->where('locale', $locale)->latest('version')
                ->limit(100)->get(['version', 'actor_id', 'created_at']),
        ]]);
    }

    public function import(ImportTranslationRequest $request, ManagedLanguage $languages, string $locale, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $data, $locale, $audit, $languages) {
            abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

            $version = ($languages->latest($locale)->version ?? 0) + 1;
            DB::table('translation_versions')->insert([
                'locale' => $locale, 'version' => $version,
                'entries' => json_encode((object) $data['entries'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'actor_id' => $request->user()->id, 'created_at' => now(),
            ]);
            $audit->record('language.imported', null, ['locale' => $locale, 'version' => $version, 'key_count' => count($data['entries'])]);

            return $this->translationVersion($languages, $locale, $request->safe()->nullableInteger('version'));
        }, 3);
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
            'locale' => $locale, 'version' => $version->version ?? 0, 'entries' => (object) $languages->entries($version),
        ]])->header('Content-Language', $locale);
    }
}
