<?php

namespace App\Services\TranslationManagement;

use App\Models\Users\User;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\DB;

final class PublishedTranslations
{
    public function __construct(private readonly ManagedLanguage $languages) {}

    /**
     * The caller owns the database transaction covering the corresponding revisions.
     *
     * @param  array<string, string|null>  $changes
     */
    public function apply(User $actor, string $locale, array $changes): void
    {
        $current = $this->languages->latest($locale);
        $before = $this->languages->entries($current);
        $entries = $before;
        foreach ($changes as $key => $text) {
            $aliases = array_keys(EnumTranslationRegistry::publicLegacyAliases(), $key, true);
            foreach ([$key, ...array_intersect($aliases, array_keys($before))] as $entryKey) {
                if ($text === null) {
                    unset($entries[$entryKey]);
                } else {
                    $entries[$entryKey] = $text;
                }
            }
        }

        if ($before === $entries) {
            return;
        }

        DB::table('translation_versions')->insert([
            'locale' => $locale,
            'version' => ($current->version ?? 0) + 1,
            'entries' => json_encode((object) $entries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'actor_id' => $actor->id,
            'created_at' => now(),
        ]);
    }
}
