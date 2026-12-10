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
        return new FileLoader($this->files, $this->paths);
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
        return $this->isolated?->loadTranslations($locale, $group)
            ?? parent::getTranslationsForTranslationLoaders($locale, $group, $namespace);
    }
}
