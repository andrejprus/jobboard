<?php

namespace App\Services\Localization;

use App\Enums\Localization\PublicEnumGroup;
use BackedEnum;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use UnitEnum;

/**
 * @phpstan-type GroupSummary array{module: string, class: class-string<BackedEnum>, public: bool, admin: bool}
 * @phpstan-type CaseDetails array{name: string, value: string|int, translation_key: string, description_key: ?string, color: string, icon: ?string, public: bool}
 * @phpstan-type GroupDetails array{module: string, class: class-string<BackedEnum>, public: bool, admin: bool, cases: list<CaseDetails>}
 */
final class EnumTranslationRegistry
{
    /** @var array<string, class-string<BackedEnum>> */
    private readonly array $groups;

    /** @var array<class-string<BackedEnum>, string> */
    private readonly array $groupsByClass;

    /** @var array<class-string<BackedEnum>, string> */
    private readonly array $technical;

    /** @var array<class-string<BackedEnum>, list<string|int>> */
    private readonly array $descriptions;

    /** @var array<class-string<BackedEnum>, array<string|int, array{string, string}>> */
    private readonly array $presentation;

    /**
     * @param array{
     *     groups: array<string, class-string<BackedEnum>>,
     *     technical: array<class-string<BackedEnum>, string>,
     *     descriptions: array<class-string<BackedEnum>, list<string|int>>,
     *     presentation: array<class-string<BackedEnum>, array<string|int, array{string, string}>>
     * }|null $definition
     */
    public function __construct(?array $definition = null)
    {
        $definition ??= config('enum-translations');
        $this->groups = $definition['groups'];
        $this->groupsByClass = array_flip($definition['groups']);
        $this->technical = $definition['technical'];
        $this->descriptions = $definition['descriptions'];
        $this->presentation = $definition['presentation'];
        if (count($this->groups) !== count($this->groupsByClass)) {
            throw new LogicException('An enum can only have one translation group.');
        }
    }

    /** @return array<class-string<BackedEnum>, string> Class names mapped to technical translation identifiers. */
    public function technical(): array
    {
        return $this->technical;
    }

    /** @return array<string, class-string<BackedEnum>> */
    public function groups(): array
    {
        return $this->groups;
    }

    /** @return list<BackedEnum> */
    public function cases(string $group): array
    {
        return isset($this->groups[$group]) ? $this->groups[$group]::cases() : [];
    }

    public function groupFor(BackedEnum $case): string
    {
        return $this->groupsByClass[$case::class] ?? throw new LogicException('Enum does not have a translation group.');
    }

    public function translationKey(BackedEnum $case): string
    {
        if (isset($this->technical[$case::class])) {
            return 'enum_registry.cases.'.Str::snake(class_basename($case)).'.'.$case->name;
        }

        $segment = strtr(strtolower((string) $case->value), ['.' => '_', '-' => '_', ':' => '_']);

        return 'enums.'.$this->groupFor($case).'.'.$segment.'.label';
    }

    public function descriptionKey(BackedEnum $case): ?string
    {
        $values = $this->descriptions[$case::class] ?? [];

        return in_array($case->value, $values, true)
            ? substr($this->translationKey($case), 0, -strlen('label')).'description'
            : null;
    }

    /** @return array{string, ?string} */
    public function presentation(BackedEnum $case): array
    {
        return $this->presentation[$case::class][$case->value] ?? ['neutral', null];
    }

    /** @return array<string, array{group: string, value: string|int, name: string}> */
    public function keys(): array
    {
        $entries = [];
        foreach ($this->groups() as $group => $class) {
            foreach ($class::cases() as $case) {
                $key = $this->translationKey($case);
                if (isset($entries[$key])) {
                    throw new LogicException("Duplicate enum translation key {$key}.");
                }
                $entry = ['group' => $group, 'value' => $case->value, 'name' => $case->name];
                $entries[$key] = $entry;
                $descriptionKey = $this->descriptionKey($case);
                if ($descriptionKey !== null) {
                    $entries[$descriptionKey] = $entry;
                }
            }
        }

        return $entries;
    }

    /** @return array<string, string> Historical HTTP key => canonical translation key. */
    public static function publicLegacyAliases(): array
    {
        static $aliases;
        if ($aliases === null) {
            $registry = new self;
            $aliases = [];
            foreach (PublicEnumGroup::cases() as $group) {
                foreach ($group->choices() as $case) {
                    $aliases[$group->translationKey($case)] = $registry->translationKey($case);
                }
            }
        }

        return $aliases;
    }

    /** @param array<string, mixed> $entries @return array<string, mixed> */
    public static function canonicalizeLegacyOverrides(array $entries): array
    {
        foreach (self::publicLegacyAliases() as $legacy => $key) {
            if (array_key_exists($legacy, $entries)) {
                $entries[$key] ??= $entries[$legacy];
                unset($entries[$legacy]);
            }
        }

        return $entries;
    }

    /** @return list<class-string<UnitEnum>> */
    public function unclassified(?string $directory = null): array
    {
        $known = array_fill_keys([...array_values($this->groups), ...array_keys($this->technical())], true);
        $directory ??= app_path();
        $classes = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $class = (basename($directory) === 'Enums' ? 'App\\Enums\\' : 'App\\').str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
            // Do not autoload every controller and console command during discovery.
            if (! isset($known[$class]) && str_contains(file_get_contents($file->getPathname()), 'enum ') && enum_exists($class)) {
                $classes[] = $class;
            }
        }
        sort($classes);

        return $classes;
    }

    /** @return list<string> */
    public function requiredKeys(): array
    {
        $keys = array_keys($this->keys());
        foreach ($this->technical() as $class => $note) {
            $keys[] = 'enum_registry.technical.'.$note;
            foreach ($class::cases() as $case) {
                $keys[] = $this->translationKey($case);
            }
        }

        return array_values(array_unique($keys));
    }

    /** @return array<string, list<string>> */
    public function missingInstalledLabels(?string $directory = null): array
    {
        $keys = $this->requiredKeys();
        $missing = [];
        foreach (glob(($directory ?? lang_path()).'/*', GLOB_ONLYDIR) as $localeDirectory) {
            $entries = $this->installedCatalog($localeDirectory);
            foreach ($keys as $key) {
                if (! $this->hasLabel($entries[$key] ?? null)) {
                    $missing[basename($localeDirectory)][] = $key;
                }
            }
        }

        return $missing;
    }

    /** @return array<string, list<string>> */
    public function staleInstalledLabels(): array
    {
        $known = array_fill_keys($this->requiredKeys(), true);
        $stale = [];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $directory) {
            $files = $this->installedCatalog($directory);
            foreach (array_keys($files) as $key) {
                if (str_starts_with($key, 'enum_registry.') && ! str_starts_with($key, 'enum_registry.cases.')) {
                    continue;
                }
                if (! isset($known[$key])) {
                    $stale[basename($directory)][] = $key;
                }
            }
        }

        return $stale;
    }

    /** @return array<string, string> */
    public function installedCatalog(string $directory): array
    {
        $catalogs = [];
        foreach (['enums', 'enum_registry'] as $group) {
            $file = $directory.'/'.$group.'.php';
            if (is_file($file)) {
                $catalogs[$group] = require $file;
            }
        }

        return Arr::dot($catalogs);
    }

    public function hasLabel(mixed $label): bool
    {
        return is_string($label) && trim($label) !== '';
    }

    /** @return array<string, GroupSummary> */
    public function groupSummaries(): array
    {
        $catalog = [];
        foreach ($this->groups as $group => $class) {
            $catalog[$group] = [
                'module' => explode('\\', $class)[2],
                'class' => $class,
                'public' => PublicEnumGroup::tryFrom($group) !== null,
                'admin' => true,
            ];
        }

        return $catalog;
    }

    /** @return GroupDetails|null */
    public function groupDetails(string $group): ?array
    {
        $summary = $this->groupSummaries()[$group] ?? null;
        if ($summary === null) {
            return null;
        }

        $publicCases = PublicEnumGroup::tryFrom($group)?->choices() ?? [];
        $cases = [];
        foreach ($this->cases($group) as $case) {
            [$color, $icon] = $this->presentation($case);
            $cases[] = [
                'name' => $case->name,
                'value' => $case->value,
                'translation_key' => $this->translationKey($case),
                'description_key' => $this->descriptionKey($case),
                'color' => $color,
                'icon' => $icon,
                'public' => in_array($case, $publicCases, true),
            ];
        }

        return [...$summary, 'cases' => $cases];
    }

    /** @return array<string, GroupDetails> */
    public function catalog(): array
    {
        $catalog = [];
        foreach (array_keys($this->groups) as $group) {
            $catalog[$group] = $this->groupDetails($group);
        }

        return $catalog;
    }
}
