<?php

namespace App\Console\Commands\Icons;

use App\Models\Icons\IconEntry;
use App\Services\Localization\UiLanguageCatalog;
use App\Support\Icons\TablerIconCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(
    name: 'icons:validate',
    description: 'Validate the local Tabler icon catalog and its integration',
    aliases: ['icons:coverage', 'icons:missing', 'icons:duplicates', 'icons:translations', 'icons:report'],
)]
final class AuditTablerIcons extends Command
{
    protected $name = 'icons:validate';

    private const VERIFIED = 'TABLER ICONS VERIFIED';

    protected $aliases = ['icons:coverage', 'icons:missing', 'icons:duplicates', 'icons:translations', 'icons:report'];

    protected function getOptions(): array
    {
        return [new InputOption('json', null, InputOption::VALUE_NONE, __('console.translation_scan.json'))];
    }

    public function handle(UiLanguageCatalog $translations): int
    {
        $operation = $this->input->getFirstArgument();
        $catalog = TablerIconCatalog::manifest();
        $entries = $catalog['icons'];
        $codes = array_column($entries, 'code');
        $variants = array_count_values(array_column($entries, 'variant'));
        $duplicates = array_keys(array_filter(array_count_values($codes), static fn (int $count): bool => $count > 1));
        $missing = $this->missing($codes, $catalog['semantic']);
        $translationGaps = $this->translationGaps($translations);
        $model = new IconEntry;
        $installed = Schema::hasTable($model->getTable())
            ? $model->newQuery()->where('library', TablerIconCatalog::LIBRARY)->where('is_active', true)->count()
            : null;

        $evidence = match ($operation) {
            'icons:missing' => ['missing' => $missing],
            'icons:duplicates' => ['duplicates' => $duplicates],
            'icons:translations' => ['translation_gaps' => $translationGaps],
            default => [
                'version' => $catalog['version'],
                'catalog' => count($entries),
                'outline' => $variants['outline'] ?? 0,
                'filled' => $variants['filled'] ?? 0,
                'categories' => count(array_unique(array_column($entries, 'category'))),
                'semantic' => count($catalog['semantic']),
                'installed' => $installed,
                'missing' => $missing,
                'duplicates' => $duplicates,
                'translation_gaps' => $translationGaps,
            ],
        };
        $this->line(json_encode($evidence, $this->option('json') ? JSON_THROW_ON_ERROR : JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        $invalid = match ($operation) {
            'icons:missing' => $missing !== [],
            'icons:duplicates' => $duplicates !== [],
            'icons:translations' => $translationGaps !== [],
            default => $missing !== [] || $duplicates !== [] || $translationGaps !== [],
        } || ($operation === 'icons:validate' && $installed !== count($codes));
        if (! $invalid && ! $this->option('json')) {
            $this->info(self::VERIFIED);
        }

        return $invalid ? self::FAILURE : self::SUCCESS;
    }

    /** @param list<string> $codes @param array<string, string> $semantic @return list<string> */
    private function missing(array $codes, array $semantic): array
    {
        $known = array_fill_keys($codes, true);
        $missing = [];
        foreach ($semantic as $key => $code) {
            if (! isset($known[$code])) {
                $missing[] = "registry: {$key} → {$code}";
            }
        }
        $known += array_fill_keys(array_keys($semantic), true);

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (! in_array($file->getExtension(), ['vue', 'js', 'ts'], true)) {
                continue;
            }
            $source = File::get($file->getPathname());
            preg_match_all('~<UiIcon\b[^>]*?\sname=[\'\"]([a-z0-9:-]+)[\'\"]|\bicon:\s*[\'\"]([a-z0-9:-]+)[\'\"]~', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $code = $match[1] ?: $match[2];
                if (! isset($known[$code])) {
                    $missing[] = $file->getRelativePathname().': '.$code;
                }
            }
        }

        sort($missing);

        return array_values(array_unique($missing));
    }

    /** @return list<string> */
    private function translationGaps(UiLanguageCatalog $translations): array
    {
        $prefix = static fn (string $key): bool => str_starts_with($key, 'icons.');
        $default = array_filter($translations->entries('en'), $prefix, ARRAY_FILTER_USE_KEY);
        if ($default === []) {
            return ['en: no published picker keys'];
        }
        $missing = [];
        foreach (File::directories(lang_path()) as $directory) {
            $locale = basename($directory);
            foreach (array_diff_key($default, $translations->entries($locale)) as $key => $value) {
                $missing[] = "{$locale}: {$key}";
            }
        }

        return $missing;
    }
}
