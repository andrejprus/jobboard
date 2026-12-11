<?php

namespace App\Queries\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Localization\TranslationVersion;
use App\Models\Users\User;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Support\Collection;

final readonly class TranslationAuditQuery
{
    private const int AUDITED_SNAPSHOTS = 10;

    public function __construct(private TranslationEntries $entries, private TranslationCatalog $catalog) {}

    public function handle(User $actor, string $locale, ?TranslationDomain $domain): array
    {
        $entries = $this->entries->auditRecords($actor, $locale, $domain);
        $usage = $this->catalog->usageAvailable();
        $domains = [];
        foreach ($entries->groupBy(static fn (TranslationEntry $row): string => $row->definition->domain->value)->sortKeys() as $name => $rows) {
            $domains[] = ['domain' => $name, ...$this->counts($rows)];
        }

        return [
            'locale' => $locale,
            'counts' => $this->counts($entries),
            'domains' => $domains,
            'publications' => $this->publications($locale, $entries->all()),
            'registry_available' => $usage,
            'unreferenced_candidates' => $usage
                ? $entries->filter(static fn (TranslationEntry $row): bool => $row->definition->usageLocations === [])->count()
                : null,
        ];
    }

    /** @param Collection<array-key, TranslationEntry> $entries */
    private function counts(Collection $entries): array
    {
        $translated = $entries->filter(static fn (TranslationEntry $row): bool => $row->countsAsTranslated())->count();

        return [
            'total' => $entries->count(),
            'translated' => $translated,
            'missing' => $entries->count() - $translated,
            'outdated' => $entries->filter(static fn (TranslationEntry $row): bool => $row->status() === TranslationStatus::Outdated)->count(),
            'published' => $entries->filter(static fn (TranslationEntry $row): bool => $row->publishedOverride !== null)->count(),
        ];
    }

    /** @param array<string, TranslationEntry> $allowedKeys */
    private function publications(string $locale, array $allowedKeys): array
    {
        if ($allowedKeys === []) {
            return [];
        }

        $publications = [];
        $previous = null;
        $versions = TranslationVersion::query()->where('locale', $locale)->latest('version')
            ->limit(self::AUDITED_SNAPSHOTS + 1)->get(['version', 'entries', 'created_at'])->reverse();
        foreach ($versions as $version) {
            $current = array_intersect_key($this->catalog->published((object) $version->getRawOriginal()), $allowedKeys);
            if ($previous !== null || (int) $version->version === 1) {
                $visibleBefore = $previous ?? [];
                $changes = array_diff_assoc($current, $visibleBefore) + array_diff_key($visibleBefore, $current);
                if ($changes !== []) {
                    $publications[] = [
                        'version' => (int) $version->version,
                        'published_at' => $version->getRawOriginal('created_at'),
                        'translated_keys' => count($changes),
                    ];
                }
            }
            $previous = $current;
        }

        return array_reverse($publications);
    }
}
