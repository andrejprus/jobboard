<?php

namespace App\Console\Commands\Icons;

use App\Models\Icons\IconEntry;
use App\Services\Localization\UiLanguageCatalog;
use App\Support\Icons\LucideIconCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(
    name: 'icons:validate',
    description: 'Validate the local Lucide icon catalog and its integration',
    aliases: ['icons:coverage', 'icons:missing', 'icons:duplicates', 'icons:translations', 'icons:report'],
)]
final class AuditLucideIcons extends Command
{
    protected $name = 'icons:validate';

    private const VERIFIED = 'LUCIDE ICONS VERIFIED';

    protected $aliases = ['icons:coverage', 'icons:missing', 'icons:duplicates', 'icons:translations', 'icons:report'];

    protected function getOptions(): array
    {
        return [new InputOption('json', null, InputOption::VALUE_NONE, __('console.translation_scan.json'))];
    }

    public function handle(UiLanguageCatalog $translations): int
    {
        $operation = $this->input->getFirstArgument();
        $catalog = LucideIconCatalog::manifest();
        $entries = $catalog['icons'];
        $variants = array_count_values(array_column($entries, 'variant'));
        $known = array_column($entries, null, 'code');
        $locales = array_keys(File::json(database_path('data/system/locales.json'), flags: JSON_THROW_ON_ERROR)['locales']);
        $translationGaps = $this->translationGaps($translations, $locales, $entries);
        $missing = $this->missing($known, $catalog['semantic'], $catalog['directions']);
        [$active, $installed, $registryIssues, $installedDuplicates] = $this->registry($known);
        $duplicates = array_values(array_unique([...$this->duplicates($entries), ...$installedDuplicates]));
        $coverage = [
            'version' => $catalog['version'],
            'catalog' => count($entries),
            'outline' => $variants['outline'] ?? 0,
            'filled' => $variants['filled'] ?? 0,
            'categories' => count(array_unique(array_column($entries, 'category'))),
            'directions' => count($catalog['directions']),
            'semantic' => count($catalog['semantic']),
            'installed' => $installed,
            'active' => $active,
            'locales' => count($locales),
            'names_per_locale' => count(array_unique(array_column($entries, 'label_key'))),
        ];

        $evidence = match ($operation) {
            'icons:missing' => ['missing' => $missing, 'registry_issues' => $registryIssues],
            'icons:duplicates' => ['duplicates' => $duplicates],
            'icons:translations' => ['locales' => count($locales), 'translation_gaps' => $translationGaps],
            'icons:coverage' => [...$coverage, 'missing' => $missing, 'registry_issues' => $registryIssues],
            default => [...$coverage,
                'missing' => $missing,
                'duplicates' => $duplicates,
                'registry_issues' => $registryIssues,
                'translation_gaps' => $translationGaps,
            ],
        };
        $this->line(json_encode($evidence, $this->option('json') ? JSON_THROW_ON_ERROR : JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        $invalid = array_any($evidence, static fn (mixed $result): bool => is_array($result) && $result !== []);
        if (! $invalid && ! $this->option('json')) {
            $this->info(self::VERIFIED);
        }

        return $invalid ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<string, array<string, mixed>>  $known
     * @return array{int, int, list<string>, list<string>}
     */
    private function registry(array $known): array
    {
        if (! Schema::hasTable((new IconEntry)->getTable())) {
            return [0, 0, ['missing registry'], []];
        }
        $active = $installed = 0;
        $issues = $entries = [];
        foreach (IconEntry::query()->where('library', LucideIconCatalog::LIBRARY)->lazyById(400) as $entry) {
            $code = $entry->getAttribute('code');
            if (! isset($known[$code]) && ! $entry->getAttribute('is_active')) {
                continue;
            }
            $entries[] = $entry->only(['code', 'icon_name', 'variant', 'aliases']);
            if (! isset($known[$code])) {
                $issues[] = 'unexpected: '.$code;

                continue;
            }
            $installed++;
            $active += (int) $entry->getAttribute('is_active');
            foreach ($known[$code] as $field => $expected) {
                if (! in_array($field, ['id', 'sort_order', 'is_active'], true) && $entry->getAttribute($field) !== $expected) {
                    $issues[] = $code.'.'.$field;
                }
            }
            unset($known[$code]);
        }

        return [$active, $installed, [...$issues, ...array_keys($known)], $this->duplicates($entries)];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<string>
     */
    private function duplicates(array $entries): array
    {
        $keys = [];
        foreach ($entries as $entry) {
            $keys[] = $entry['icon_name'].'.'.$entry['variant'];
            $keys[] = $entry['code'];
            foreach ((array) $entry['aliases'] as $alias) {
                if (is_string($alias)) {
                    $keys[] = $alias;
                }
            }
        }

        return array_keys(array_filter(array_count_values($keys), static fn (int $count): bool => $count > 1));
    }

    /**
     * @param  array<string, array<string, mixed>>  $known
     * @param  array<string, string>  $semantic
     * @param  array<string, string>  $directions
     * @return list<string>
     */
    private function missing(array $known, array $semantic, array $directions): array
    {
        $missing = [];
        foreach ($semantic as $key => $code) {
            if (! isset($known[$code]) || LucideIconCatalog::canonical($key) !== $code) {
                $missing[] = "registry: {$key} → {$code}";
            }
        }
        $categories = require database_path('data/icons/reference-categories.php');
        $requested = File::json(database_path('data/icons/directions.json'), flags: JSON_THROW_ON_ERROR);
        foreach (array_keys($requested) as $key) {
            if (! isset($known[$directions[$key] ?? '']) || ($categories[$key] ?? null) !== $directions[$key]) {
                $missing[] = 'direction: '.$key;
            }
        }
        foreach ($categories as $key => $code) {
            if (! isset($known[$code])) {
                $missing[] = 'category: '.$key;
            }
        }
        foreach ($known as $code => $entry) {
            foreach ([$code, ...$entry['aliases']] as $identifier) {
                if (LucideIconCatalog::canonical($identifier) !== $code) {
                    $missing[] = 'identifier: '.$identifier;
                }
            }
        }

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (! in_array($file->getExtension(), ['vue', 'js', 'ts'], true)) {
                continue;
            }
            $source = File::get($file->getPathname());
            preg_match_all('~(?:<UiIcon\b[^>]*?\sname=|\s(?:(?:leading|trailing)-)?icon=|\bicon:\s*)[\'"]([a-z0-9:-]+)[\'"]~', $source, $matches);
            foreach ($matches[1] as $code) {
                if (! isset($known[LucideIconCatalog::canonical($code) ?? ''])) {
                    $missing[] = $file->getRelativePathname().': '.$code;
                }
            }
        }

        sort($missing);

        return array_values(array_unique($missing));
    }

    /**
     * @param  list<string>  $locales
     * @param  list<array<string, mixed>>  $entries
     * @return list<string>
     */
    private function translationGaps(UiLanguageCatalog $translations, array $locales, array $entries): array
    {
        $required = array_filter($translations->entries('en'), static fn (string $key): bool => str_starts_with($key, 'icons.'), ARRAY_FILTER_USE_KEY);
        foreach ($entries as $icon) {
            $required[$icon['label_key']] = true;
            $required[$icon['description_key']] = true;
            $required['icons.category.'.$icon['category']] = true;
        }
        $missing = [];
        foreach ($locales as $locale) {
            $messages = $translations->entries($locale);
            foreach (array_keys(array_diff_key($required, $messages)) as $key) {
                $missing[] = "{$locale}: {$key}";
            }
            $description = $messages['icons.picker.description'] ?? '';
            foreach (['{name}', '{category}', '{style}'] as $placeholder) {
                if (! str_contains($description, $placeholder)) {
                    $missing[] = $locale.': icons.picker.description '.$placeholder;
                }
            }
        }

        return $missing;
    }
}
