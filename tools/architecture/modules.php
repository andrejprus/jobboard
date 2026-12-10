<?php

declare(strict_types=1);

namespace JobBoard\Architecture;

use App\Enums\BusinessModule;
use FilesystemIterator;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ModuleArchitecture
{
    private const LAYERS = [
        'Actions', 'Contracts', 'Data', 'Enums', 'Events', 'Exceptions', 'Filters',
        'Jobs', 'Listeners', 'Notifications', 'Queries', 'Rules', 'Services', 'Support',
    ];

    private readonly Parser $parser;

    /** @param array<class-string, list<string>> $exports */
    public function __construct(private readonly array $exports)
    {
        $this->parser = (new ParserFactory)->createForNewestSupportedVersion();
    }

    /** @return list<string> */
    public function inspect(string $consumer, string $source): array
    {
        return array_values(array_filter($this->references($source), fn (string $target): bool => $this->owner($target) !== $consumer && ! in_array($consumer, $this->exports[$target] ?? [], true)));
    }

    /** @return list<string> */
    public function references(string $source): array
    {
        $nodes = (new NodeTraverser(new NameResolver))->traverse($this->parser->parse($source) ?? []);
        $references = [];
        foreach ((new NodeFinder)->findInstanceOf($nodes, Name::class) as $name) {
            $target = $name->toString();
            if ($this->owner($target) !== null || preg_match('/^App\\\\(?:Http|Providers|Modules|Validation)\\\\/', $target)) {
                $references[$target] = true;
            }
        }
        $names = array_keys($references);
        sort($names);

        return $names;
    }

    /** @return list<string> */
    public function project(string $root): array
    {
        $findings = [];
        $known = array_column(BusinessModule::cases(), 'name');
        $used = [];
        $dependencies = [];
        foreach ($this->moduleSources($root) as $relative => $consumer) {
            if (! in_array($consumer, $known, true)) {
                $findings[] = "$relative does not belong to a registered module";

                continue;
            }
            foreach ($this->references(file_get_contents($root.'/app/'.$relative)) as $target) {
                $owner = $this->owner($target);
                if ($owner === $consumer) {
                    continue;
                }
                // Domain value contracts are shared without invoking the owning module's operations.
                if ($owner !== null && ! (str_starts_with($target, 'App\\Enums\\') && enum_exists($target))) {
                    $dependencies[$consumer][$owner] = true;
                }
                $used[$target][$consumer] = true;
                if (! in_array($consumer, $this->exports[$target] ?? [], true)) {
                    $findings[] = "$relative cannot depend on $target";
                }
            }
        }

        foreach ($this->exports as $target => $consumers) {
            foreach ($consumers as $consumer) {
                if (! isset($used[$target][$consumer])) {
                    $findings[] = "Unused module export $target for $consumer";
                }
            }
        }
        if ($cycle = self::dependencyCycle(array_map(array_keys(...), $dependencies))) {
            $findings[] = 'Cyclic module dependency: '.implode(' -> ', $cycle);
        }
        sort($findings);

        return $findings;
    }

    /** @param array<string, list<string>> $dependencies */
    public static function dependencyCycle(array $dependencies): ?array
    {
        $visiting = [];
        $visited = [];
        $visit = static function (string $module) use ($dependencies, &$visit, &$visiting, &$visited): ?array {
            if (isset($visiting[$module])) {
                return [...array_slice(array_keys($visiting), $visiting[$module]), $module];
            }
            if (isset($visited[$module])) {
                return null;
            }

            $visiting[$module] = count($visiting);
            foreach ($dependencies[$module] ?? [] as $target) {
                if ($cycle = $visit($target)) {
                    return $cycle;
                }
            }
            unset($visiting[$module]);
            $visited[$module] = true;

            return null;
        };

        foreach (array_keys($dependencies) as $module) {
            if ($cycle = $visit($module)) {
                return $cycle;
            }
        }

        return null;
    }

    private function owner(string $class): ?string
    {
        $parts = explode('\\', $class, 4);
        if (count($parts) !== 4 || $parts[0] !== 'App' || ! in_array($parts[1], self::LAYERS, true)) {
            return null;
        }

        return $parts[2];
    }

    /** @return iterable<string, string> */
    private function moduleSources(string $root): iterable
    {
        foreach (self::LAYERS as $layer) {
            $directory = $root.'/app/'.$layer;
            if (! is_dir($directory)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($directory) + 1);
                $owner = strstr($relative, '/', true);
                if ($owner !== false) {
                    yield $layer.'/'.$relative => $owner;
                }
            }
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__, 2);
    require $root.'/vendor/autoload.php';
    $architecture = new ModuleArchitecture(require __DIR__.'/module-exports.php');
    $findings = $architecture->project($root);
    if ($findings !== []) {
        fwrite(STDERR, implode(PHP_EOL, $findings).PHP_EOL);
        exit(1);
    }
    echo 'MODULE BOUNDARIES VERIFIED'.PHP_EOL;
}
