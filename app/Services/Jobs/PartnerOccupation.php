<?php

namespace App\Services\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\PartnerFeed;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** @phpstan-type Path array{category_id: ?int, subcategory_id: ?int, profession_id: ?int} */
final class PartnerOccupation
{
    private const UNKNOWN = ['category_id' => null, 'subcategory_id' => null, 'profession_id' => null];

    /** @var array<string, Path> */
    private array $roots = [];

    /** @var array<string, Path> */
    private array $branches = [];

    /** @var array<string, Path> */
    private array $roles = [];

    /** @var array<string, array<string, list<string>>> */
    private array $names = [];

    /** @var array<string, string> */
    private array $sectors = [];

    /** @var array<string, array<string, string|null>> */
    private array $labels = [];

    /** @return Path */
    public function resolve(PartnerFeed $feed, ?string $category, string $title): array
    {
        if (! $this->names) {
            $this->load();
        }

        // JobStream supplies an occupation separately from the free-form headline.
        // NVA supplies the official occupation as the title and a broader sector.
        $sector = self::key($category ?? '');
        if ($feed === PartnerFeed::JobStream && $sector !== '') {
            $path = $this->matchName($feed, $sector);
            if ($path !== null) {
                return $path;
            }
        }
        $path = $this->matchName($feed, self::key($title));
        if ($path !== null) {
            return $path;
        }

        return $feed === PartnerFeed::Nva ? ($this->roots[$this->sectors[$sector] ?? ''] ?? self::UNKNOWN) : self::UNKNOWN;
    }

    /** @return Path|null */
    private function matchName(PartnerFeed $feed, string $occupation): ?array
    {
        // Each entry ends with the shared ISCO group or sector. Earlier entries
        // are individual LPK or ESCO professions in order of preference.
        $codes = $this->names[$feed->value][$occupation] ?? [];
        $group = array_pop($codes);
        $fallback = $group === null ? null : ($this->branches[$group] ?? $this->roots[$group] ?? null);
        foreach ($codes as $code) {
            $path = $this->roles[$code] ?? null;
            if ($path !== null) {
                return $path;
            }
        }

        // Accept an editor's exact translated name only when it uniquely identifies
        // a role and agrees with any known official group.
        $label = $this->labels[$feed->value][$occupation] ?? null;
        if ($label !== null) {
            $role = $this->roles[$label];
            if ($group === null || ($fallback !== null && $role['subcategory_id'] !== null && $role['subcategory_id'] === $fallback['subcategory_id'])) {
                return $role;
            }
        }

        return $fallback;
    }

    private static function key(string $name): string
    {
        return str_replace([' /', '/ '], '/', mb_strtolower(Str::squish($name)));
    }

    private function load(): void
    {
        $map = File::json(database_path('data/occupations/jobboard-partner-map.json'), JSON_THROW_ON_ERROR);
        $this->sectors = $map['sectors'];
        foreach (PartnerFeed::cases() as $feed) {
            $this->names[$feed->value] = $map[$feed->value];
        }

        // Resolve stable codes against the current tree once per import. A disabled
        // or missing parent cuts the path, even if its children are still active.
        $parents = [];
        foreach ([ReferenceKind::Categories, ReferenceKind::Subcategories, ReferenceKind::Professions] as $kind) {
            $entries = ReferenceEntry::query()->where('active', true)->where('kind', $kind)
                ->select(['id', 'parent_id', 'native_id', 'code', 'labels']);
            foreach ($entries->cursor() as $entry) {
                if ($kind === ReferenceKind::Categories) {
                    if ($entry->native_id === null) {
                        continue;
                    }
                    $path = ['category_id' => (int) $entry->native_id] + self::UNKNOWN;
                } else {
                    $path = $parents[$entry->parent_id] ?? null;
                    if ($path === null) {
                        continue;
                    }
                    $path[$kind === ReferenceKind::Subcategories ? 'subcategory_id' : 'profession_id'] = (int) $entry->id;
                }
                if ($kind !== ReferenceKind::Professions) {
                    $parents[$entry->id] = $path;
                    if ($kind === ReferenceKind::Categories) {
                        $this->roots[$entry->code] = $path;
                    } else {
                        $this->branches[$entry->code] = $path;
                    }

                    continue;
                }

                $this->roles[$entry->code] = $path;
                $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                foreach (['LV' => 'lv', 'SE' => 'sv'] as $source => $locale) {
                    if (filled($labels[$locale] ?? null)) {
                        $name = self::key($labels[$locale]);
                        $this->labels[$source][$name] = array_key_exists($name, $this->labels[$source] ?? []) ? null : $entry->code;
                    }
                }
            }
        }
    }
}
