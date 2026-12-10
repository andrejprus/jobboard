<?php

namespace App\Services\Localization;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\TranslationServiceProvider;
use ReflectionClass;
use Spatie\TranslationLoader\TranslationLoaderManager;

final class PublishedTranslationManager extends TranslationLoaderManager
{
    private ?PublishedTranslationLoader $isolated = null;

    public function __construct(Filesystem $files, string $path)
    {
        $framework = (new ReflectionClass(TranslationServiceProvider::class))->getFileName();

        parent::__construct($files, [dirname($framework).'/lang', $path]);
    }

    public function filesOnly(): FileLoader
    {
        $files = new FileLoader($this->files, $this->paths);
        foreach ($this->namespaces() as $namespace => $hint) {
            $files->addNamespace($namespace, $hint);
        }
        foreach ($this->jsonPaths() as $path) {
            $files->addJsonPath($path);
        }

        return $files;
    }

    public function isolated(array $locales, Collection $publications): self
    {
        $manager = clone $this;
        $manager->isolated = new PublishedTranslationLoader;
        $manager->isolated->prime($locales, $publications);

        return $manager;
    }

    protected function getTranslationsForTranslationLoaders(string $locale, string $group, ?string $namespace = null): array
    {
        return $this->isolated?->loadTranslations($locale, $group, $namespace)
            ?? parent::getTranslationsForTranslationLoaders($locale, $group, $namespace);
    }

    public function load($locale, $group, $namespace = null): array
    {
        $lines = parent::load($locale, $group, $namespace);
        if (! is_string($namespace)
            || ! isset($this->hints[$namespace])
            || $this->isUnsafePathSegment($locale)
            || $this->isUnsafePathSegment($group)
            || ! VendorTranslationCatalog::allows($namespace, $group)) {
            return $lines;
        }

        return array_replace_recursive($lines, $this->getTranslationsForTranslationLoaders($locale, $group, $namespace));
    }
}
