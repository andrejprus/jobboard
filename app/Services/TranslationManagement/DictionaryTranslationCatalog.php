<?php

namespace App\Services\TranslationManagement;

use App\Actions\Geography\WriteGeographyAction;
use App\Actions\JobCategories\WriteReference;
use App\Data\TranslationManagement\DictionaryTranslationTarget;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Queries\Geography\GeographicReferences;
use App\Services\JobCategories\ReferenceCatalog;

final readonly class DictionaryTranslationCatalog
{
    public function __construct(
        private ReferenceCatalog $references,
        private WriteReference $writeReference,
        private WriteGeographyAction $writeGeography,
    ) {}

    /** @return list<array{id: string, fields: list<string>}> */
    public function groups(): array
    {
        return array_map(static fn (string $kind): array => [
            'id' => $kind, 'fields' => array_column(self::fields($kind), 'value'),
        ], self::kinds());
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_values(array_merge(
            array_diff(ReferenceCatalog::KINDS, ReferenceCatalog::READ_ONLY_KINDS),
            array_keys(GeographicReferences::KINDS),
        ));
    }

    /** @return list<DictionaryTranslationField> */
    private static function fields(string $kind): array
    {
        return isset(GeographicReferences::KINDS[$kind]) ? [DictionaryTranslationField::Name] : DictionaryTranslationField::cases();
    }

    public function get(string $kind, int $id, DictionaryTranslationField $field): DictionaryTranslationTarget
    {
        abort_unless(in_array($kind, self::kinds(), true) && in_array($field, self::fields($kind), true), 404);

        return $this->target($kind, $this->references->find($kind, $id), $field) ?? abort(404);
    }

    /** @return array<string, DictionaryTranslationTarget> */
    public function targets(string $kind, object $record): array
    {
        $targets = [];
        foreach (self::fields($kind) as $field) {
            if (($target = $this->target($kind, $record, $field)) !== null) {
                $targets[$field->value] = $target;
            }
        }

        return $targets;
    }

    private function target(string $kind, object $record, DictionaryTranslationField $field): ?DictionaryTranslationTarget
    {
        $source = $record->{$field->value} ?? null;
        if (! is_string($source) || trim($source) === '') {
            return null;
        }

        $stored = $record->{$field->column()} ?? '{}';
        $translations = json_decode($stored, true, flags: JSON_THROW_ON_ERROR) ?? [];

        return new DictionaryTranslationTarget($kind, $record->id, $field, $source, $translations);
    }

    public function publish(DictionaryTranslationTarget $target, string $locale, string $text): void
    {
        $translations = [$locale => $text] + $target->translations;
        $kind = $target->kind;
        if (isset(GeographicReferences::KINDS[$kind])) {
            $this->writeGeography->publishNameTranslations(GeographicReferences::KINDS[$kind], $target->id, $translations);

            return;
        }

        $this->writeReference->run($kind, $target->id, [$target->field->column() => $translations]);
    }
}
