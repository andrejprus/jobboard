<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\TranslationManagement\TranslationRevision;

final readonly class DictionaryTranslationTarget
{
    /** @param array<string, mixed> $translations */
    public function __construct(
        public string $kind,
        public int $id,
        public DictionaryTranslationField $field,
        private string $source,
        public array $translations,
    ) {}

    public function key(): string
    {
        return 'dictionary.'.$this->kind.'.'.$this->id.'.'.$this->field->value;
    }

    public function definition(?string $published): TranslationKey
    {
        return new TranslationKey(
            $this->key(), $this->kind, TranslationDomain::Dictionaries, $this->source, false,
            contextVersion: $published === null ? '' : hash('sha256', $published), dictionaryField: $this->field, sourceLocale: null,
        );
    }

    public function entry(string $locale, ?TranslationRevision $revision, ?string $publication = null): TranslationEntry
    {
        $stored = $this->translations[$locale] ?? null;
        $published = $publication ?? (is_string($stored) && trim($stored) !== '' ? $stored : null);

        return new TranslationEntry($this->definition($published), $locale, $revision, null, $published);
    }
}
