<?php

namespace App\Actions\Localization;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageLanguages
{
    public function __construct(private readonly ManagedLanguage $languages, private readonly AuditLogger $audit) {}

    public function save(string $locale, array $data): array
    {
        $language = DB::transaction(function () use ($data, $locale) {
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

            $this->audit->record('language.saved', null, ['locale' => $locale, 'active' => (bool) $data['active'], 'is_default' => $default]);

            return DB::table('managed_languages')->where('code', $locale)->firstOrFail();
        }, 3);

        return $this->languages->coverage($language);
    }

    public function import(User $actor, string $locale, array $data, ?int $requestedVersion): array
    {
        return DB::transaction(function () use ($data, $locale, $actor, $requestedVersion) {
            $this->languages->requireAvailable($locale);

            $version = ($this->languages->latest($locale)->version ?? 0) + 1;
            DB::table('translation_versions')->insert([
                'locale' => $locale, 'version' => $version,
                'entries' => json_encode((object) $data['entries'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            $this->audit->record('language.imported', null, ['locale' => $locale, 'version' => $version, 'key_count' => count($data['entries'])]);

            return $this->languages->version($locale, $requestedVersion);
        }, 3);
    }
}
