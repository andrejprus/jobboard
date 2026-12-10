<?php

namespace App\Actions\Localization;

use App\Enums\Localization\LocaleDirection;
use App\Models\Localization\ManagedLocale;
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
            $existing = ManagedLocale::query()->lockForUpdate()->find($locale);
            $default = (bool) ($data['is_default'] ?? $existing->is_default ?? false);
            if (($existing?->is_default && ! $default) || ($default && ! $data['active'])) {
                throw ValidationException::withMessages(['is_default' => [__('admin_validation.default_language_requires_replacement')]]);
            }

            if ($default) {
                DB::table('managed_languages')->where('code', '!=', $locale)->where('is_default', true)
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            $record = $existing ?? new ManagedLocale;
            $fallback = array_key_exists('fallback_locale', $data) ? $data['fallback_locale'] : $record->fallback_locale;
            $this->validateFallback($locale, $fallback, (bool) $data['active']);
            if ($data['active'] && ! $record->active && (array_key_exists('is_required', $data) || $record->is_required)) {
                $readiness = $this->languages->coverage((object) ['code' => $locale, 'name' => $data['name'], 'active' => false, 'is_default' => false]);
                $critical = array_filter($readiness['missing'], static fn (string $key): bool => str_starts_with($key, 'validation.')
                    || str_starts_with($key, 'auth.') || str_starts_with($key, 'navigation.') || str_starts_with($key, 'security.'));
                $required = $data['is_required'] ?? $record->is_required;
                if ($critical !== [] || ($required && $readiness['translation_percent'] < config('translation-management.required_coverage', 95))) {
                    throw ValidationException::withMessages(['active' => [__('translations.errors.coverage')]]);
                }
            }

            $record->code = $locale;
            $record->fill([
                ...$data, 'is_default' => $default,
                'direction' => array_key_exists('direction', $data)
                    ? ($data['direction'] === null ? null : LocaleDirection::from($data['direction']))
                    : $record->direction,
                'activated_at' => $data['active'] ? ($record->activated_at ?? now()) : null,
            ]);
            if (array_key_exists('labels', $data)) {
                $record->replaceTranslations('labels', $data['labels']);
            }
            $record->save();

            $this->audit->record('language.saved', null, ['locale' => $locale, 'active' => (bool) $data['active'], 'is_default' => $default]);

            return DB::table('managed_languages')->where('code', $locale)->firstOrFail();
        }, 3);

        return $this->languages->coverage($language);
    }

    private function validateFallback(string $locale, ?string $fallback, bool $active): void
    {
        $graph = DB::table('managed_languages')->pluck('fallback_locale', 'code');
        if (! $active && DB::table('managed_languages')->where('active', true)->where('fallback_locale', $locale)->exists()) {
            throw ValidationException::withMessages(['active' => [__('translations.errors.fallback_in_use')]]);
        }
        if ($fallback !== null && ! DB::table('managed_languages')->where('code', $fallback)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['fallback_locale' => [__('validation.exists', ['attribute' => __('translations.fields.fallback')])]]);
        }

        $visited = [$locale => true];
        while ($fallback !== null) {
            if (isset($visited[$fallback])) {
                throw ValidationException::withMessages(['fallback_locale' => [__('translations.errors.fallback_cycle')]]);
            }
            $visited[$fallback] = true;
            $fallback = $graph->get($fallback);
        }
    }

    public function import(User $actor, string $locale, array $data, ?int $requestedVersion): array
    {
        return DB::transaction(function () use ($data, $locale, $actor, $requestedVersion) {
            $this->languages->requireAvailable($locale);

            $current = $this->languages->latest($locale);
            $version = ($current->version ?? 0) + 1;
            $entries = $data['entries'] + $this->languages->vendorOverrides($current);
            DB::table('translation_versions')->insert([
                'locale' => $locale, 'version' => $version,
                'entries' => json_encode((object) $entries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            $this->audit->record('language.imported', null, ['locale' => $locale, 'version' => $version, 'key_count' => count($data['entries'])]);

            return $this->languages->version($locale, $requestedVersion);
        }, 3);
    }
}
