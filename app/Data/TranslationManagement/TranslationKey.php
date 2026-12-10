<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;

final readonly class TranslationKey
{
    public const string SOURCE_LOCALE = 'en';

    /** @param list<array{file: string, line: int, kind: string}> $usageLocations */
    public function __construct(
        public string $key,
        public string $group,
        public TranslationDomain $domain,
        public string $sourceText,
        public bool $usesVueFormat,
        public array $usageLocations = [],
        public ?string $contextVersion = null,
        public ?DictionaryTranslationField $dictionaryField = null,
        public ?string $sourceLocale = self::SOURCE_LOCALE,
    ) {}

    public function sourceHash(): string
    {
        return hash('sha256', $this->contextVersion === null ? $this->sourceText : $this->sourceText."\0".$this->contextVersion);
    }

    public function namespace(): ?string
    {
        $namespace = strstr($this->key, '::', true);

        return $namespace === false ? null : $namespace;
    }

    public function messageFormat(): string
    {
        if ($this->dictionaryField !== null) {
            return 'plain_text';
        }

        if (str_contains($this->sourceText, '|')
            && (str_contains($this->sourceText, ':count') || preg_match('/(?:^|\|)\s*(?:\{\d+\}|\[\d+,)/', $this->sourceText))) {
            return 'laravel_plural';
        }
        if ($this->usesVueFormat && (preg_match('/\{[a-z0-9_-]+\}/i', $this->sourceText) || str_contains($this->sourceText, ' | '))) {
            return 'vue_message';
        }

        return preg_match('/(?<![\w\/]):[a-z][a-z0-9_]*/i', $this->sourceText) ? 'laravel_message' : 'plain_text';
    }

    public function referenceStatus(): string
    {
        if ($this->usageLocations === []) {
            return 'unknown';
        }

        return array_any($this->usageLocations, static fn (array $usage): bool => $usage['kind'] !== 'dynamic') ? 'static' : 'dynamic';
    }
}
