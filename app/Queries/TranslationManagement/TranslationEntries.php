<?php

namespace App\Queries\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TranslationEntries
{
    public function __construct(private readonly ManagedLanguage $languages, private readonly TranslationCatalog $catalog) {}

    /**
     * @return LengthAwarePaginator<int, TranslationEntry>
     */
    public function page(User $actor, string $locale, ?string $search, ?TranslationDomain $domain, ?string $group, ?TranslationStatus $status, int $perPage, int $page): LengthAwarePaginator
    {
        TranslationAccess::assert($actor, $locale, $domain?->value);
        $this->languages->requireAvailable($locale);

        $needle = $search === null ? null : mb_strtolower($search);
        $entries = $this->records($actor, $locale)->filter(static function (TranslationEntry $entry) use ($needle, $domain, $group, $status): bool {
            $definition = $entry->definition;
            if (($domain !== null && $definition->domain !== $domain)
                || ($group !== null && $definition->group !== $group)
                || ($status !== null && $entry->status() !== $status)) {
                return false;
            }

            return $needle === null
                || str_contains(mb_strtolower($definition->key), $needle)
                || str_contains(mb_strtolower($definition->sourceText), $needle)
                || str_contains(mb_strtolower($entry->text() ?? ''), $needle);
        });

        return new LengthAwarePaginator(
            $entries->forPage($page, $perPage)->values(),
            $entries->count(), $perPage, $page,
        );
    }

    /**
     * @return LengthAwarePaginator<int, TranslationRevision>
     */
    public function history(User $actor, string $locale, string $key, int $page): LengthAwarePaginator
    {
        TranslationAccess::assert($actor, $locale);
        $this->languages->requireAvailable($locale);
        $definition = $this->catalog->definition($key);
        abort_if($definition === null, 404);
        TranslationAccess::assert($actor, $locale, $definition->domain->value);

        return TranslationRevision::query()->where('locale', $locale)->where('key', $key)
            ->latest('revision')->paginate(25, page: $page);
    }

    /** @return array{locale: string, version: int, entries: array<string, string>} */
    public function export(User $actor, string $locale): array
    {
        TranslationAccess::assert($actor, $locale);
        $this->languages->requireAvailable($locale);
        $version = $this->languages->latest($locale);
        $raw = $this->catalog->published($version) + $this->catalog->shipped($locale);
        $allowed = [];
        $entries = [];
        foreach ($this->catalog->definitions() as $key => $definition) {
            $domain = $definition->domain->value;
            $allowed[$domain] ??= TranslationAccess::allows($actor, $locale, $domain);
            if ($allowed[$domain] && isset($raw[$key])) {
                $entries[$key] = $raw[$key];
            }
        }

        return ['locale' => $locale, 'version' => $version->version ?? 0, 'entries' => $entries];
    }

    /** @return Collection<string, TranslationEntry> */
    public function auditRecords(User $actor, string $locale, ?TranslationDomain $domain): Collection
    {
        TranslationAccess::assert($actor, $locale, $domain?->value);
        $this->languages->requireAvailable($locale);

        return $this->records($actor, $locale)
            ->filter(static fn (TranslationEntry $entry): bool => $domain === null || $entry->definition->domain === $domain);
    }

    /**
     * The caller resolves the language and domain grants before requesting registry keys.
     *
     * @param  Collection<int, string>  $locales
     * @param  list<string>  $keys
     * @return array<string, array<string, TranslationEntry>>
     */
    public function byKeys(Collection $locales, array $keys): array
    {
        $publications = $this->latestPublications($locales);
        $revisions = $this->latestRevisions($locales, $keys)
            ->groupBy('locale')->map(fn (Collection $rows): Collection => $rows->keyBy('key'));
        $definitions = array_intersect_key($this->catalog->definitions(), array_fill_keys($keys, true));

        return $locales->mapWithKeys(function (string $locale) use ($definitions, $publications, $revisions): array {
            $shipped = $this->catalog->shipped($locale);
            $published = $this->catalog->published($publications->get($locale));

            return [$locale => array_map(static fn (TranslationKey $definition): TranslationEntry => new TranslationEntry(
                $definition, $locale, $revisions[$locale][$definition->key] ?? null,
                $shipped[$definition->key] ?? null, $published[$definition->key] ?? null,
            ), $definitions)];
        })->all();
    }

    /** @return array<string, mixed> */
    public function overview(User $actor, ?string $locale): array
    {
        if ($locale !== null) {
            TranslationAccess::assert($actor, $locale);
            $this->languages->requireAvailable($locale);
        }

        $languages = DB::table('managed_languages')->when($locale, fn ($query) => $query->where('code', $locale))
            ->orderByDesc('is_default')->orderBy('code')->get(['code', 'name', 'active', 'is_default'])
            ->filter(fn ($row) => TranslationAccess::allows($actor, $row->code));
        $publications = $this->latestPublications($languages->pluck('code'));
        $revisions = $this->latestRevisions($languages->pluck('code'))->groupBy('locale');
        $groups = [];
        $domains = [];
        $keys = [];

        $totals = $languages->values()->map(function ($language) use ($actor, $publications, $revisions, &$groups, &$domains, &$keys): array {
            $known = $this->records(
                $actor, $language->code, $this->catalog->published($publications->get($language->code)),
                $revisions->get($language->code, collect()),
            );
            $statuses = $known->countBy(fn (TranslationEntry $entry) => $entry->status()->value);
            $counts = $known->groupBy(fn (TranslationEntry $entry) => $entry->definition->domain->value)
                ->map(fn (Collection $rows): array => [
                    'total' => $rows->count(),
                    'translated' => $rows->filter(fn (TranslationEntry $entry) => $entry->countsAsTranslated())->count(),
                ]);
            foreach ($known as $entry) {
                $groups[$entry->definition->group] = true;
                $domains[$entry->definition->domain->value] = true;
                $keys[$entry->definition->key] = true;
            }

            return [
                'code' => $language->code,
                'name' => $language->name,
                'active' => (bool) $language->active,
                'is_default' => (bool) $language->is_default,
                'total' => $known->count(),
                'translated' => $known->filter(fn (TranslationEntry $entry) => $entry->countsAsTranslated())->count(),
                ...array_replace(
                    array_fill_keys(array_column(TranslationStatus::cases(), 'value'), 0),
                    $statuses->all(),
                ),
                'enum_missing' => $known->filter(fn (TranslationEntry $entry) => $entry->definition->domain === TranslationDomain::Enums && ! $entry->countsAsTranslated())->count(),
                'coverage' => $counts->all(),
            ];
        });
        ksort($groups);
        ksort($domains);

        return [
            'total_keys' => count($keys),
            'active_languages' => $totals->where('active', true)->count(),
            'inactive_languages' => $totals->where('active', false)->count(),
            'groups' => array_keys($groups),
            'domains' => array_keys($domains),
            'languages' => $totals->all(),
        ];
    }

    /**
     * @param  array<string, string>|null  $published
     * @param  Collection<int, TranslationRevision>|null  $revisions
     * @return Collection<string, TranslationEntry>
     */
    private function records(User $actor, string $locale, ?array $published = null, ?Collection $revisions = null): Collection
    {
        $domains = array_filter(
            array_column(TranslationDomain::cases(), 'value'),
            fn (string $domain): bool => TranslationAccess::allows($actor, $locale, $domain),
        );
        $shipped = $this->catalog->shipped($locale);
        $published ??= $this->catalog->published($this->languages->latest($locale));
        $revisions = ($revisions ?? $this->latestRevisions(collect([$locale])))->keyBy('key');

        return collect($this->catalog->definitions())
            ->filter(static fn (TranslationKey $definition): bool => in_array($definition->domain->value, $domains, true))
            ->map(static fn (TranslationKey $definition): TranslationEntry => new TranslationEntry(
                $definition, $locale, $revisions->get($definition->key),
                $shipped[$definition->key] ?? null, $published[$definition->key] ?? null,
            ));
    }

    private function latestPublications(Collection $locales): Collection
    {
        $latest = DB::table('translation_versions')->selectRaw('MAX(version) AS version, locale')
            ->whereIn('locale', $locales)->groupBy('locale');

        return DB::table('translation_versions as versions')->joinSub($latest, 'latest', fn ($join) => $join
            ->on('versions.locale', '=', 'latest.locale')->on('versions.version', '=', 'latest.version'))
            ->get(['versions.locale', 'versions.entries'])->keyBy('locale');
    }

    /** @param list<string>|null $keys @return Collection<int, TranslationRevision> */
    private function latestRevisions(Collection $locales, ?array $keys = null): Collection
    {
        $latest = TranslationRevision::query()->selectRaw('MAX(revision) AS revision, locale, key')
            ->whereIn('locale', $locales)->when($keys !== null, fn ($query) => $query->whereIn('key', $keys))
            ->groupBy(['locale', 'key']);

        return TranslationRevision::query()->joinSub($latest, 'latest', fn ($join) => $join
            ->on('translation_revisions.locale', '=', 'latest.locale')
            ->on('translation_revisions.key', '=', 'latest.key')
            ->on('translation_revisions.revision', '=', 'latest.revision'))
            ->get('translation_revisions.*');
    }
}
