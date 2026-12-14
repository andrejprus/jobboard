<?php

namespace App\Services\JobCategories;

use App\Support\Settings\EscoDataset;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileObject;

final class EditorialOccupationLabels
{
    /**
     * @param  array<string,array<string,array<string,array<string,string>>>>  $terms
     * @param  array<string,array<string,array<string,array<string,string>>>>  $originalHashes
     */
    private function __construct(private array $terms, private array $originalHashes = []) {}

    public static function open(EscoDataset $dataset): self
    {
        $base = database_path('data/occupations/translations/');
        $manifest = json_decode(file_get_contents($base.'manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        // Code-based translations refer to one exact official release.
        if ($manifest['dataset_sha256'] !== $dataset->checksum() || $manifest['version'] !== $dataset->version()) {
            return new self([]);
        }
        $terms = [];
        foreach ($manifest['files'] as $name => $record) {
            $locale = $record['language'];
            $type = $record['type'];
            $field = $record['field'];
            if (! preg_match('~^[a-zA-Z0-9_-]+/[a-z0-9-]+\.tsv$~D', $name) || ! str_starts_with($name, $locale.'/')
                || ! in_array($field, ['labels', 'descriptions'], true) || $record['status'] !== 'editorial'
                || ! is_file($base.$name) || ! hash_equals($record['sha256'], hash_file('sha256', $base.$name))) {
                throw new RuntimeException("Invalid editorial translation file {$name}.");
            }
            $count = 0;
            $file = new SplFileObject($base.$name, 'rb');
            $file->setFlags(SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
            foreach ($file as $line) {
                $values = explode("\t", $line);
                if (count($values) !== 2 || blank($values[1]) || isset($terms[$type][$values[0]][$field][$locale])) {
                    throw new RuntimeException("Duplicate or empty translation in {$name}.");
                }
                $terms[$type][$values[0]][$field][$locale] = $values[1];
                $count++;
            }
            if ($count !== $record['rows']) {
                throw new RuntimeException("Invalid editorial translation count in {$name}.");
            }
        }

        $edits = $base.'corrections.jsonl';
        $expected = $manifest['corrections'] ?? [];
        if (! is_file($edits) || ! hash_equals($expected['sha256'] ?? '', hash_file('sha256', $edits))) {
            throw new RuntimeException('Invalid ESCO editorial corrections.');
        }
        $count = 0;
        $originalHashes = [];
        $file = new SplFileObject($edits, 'rb');
        $file->setFlags(SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        foreach ($file as $line) {
            $edit = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $type = $edit['type'];
            $key = $edit['key'];
            $field = $edit['field'];
            $locale = $edit['language'];
            if (isset($terms[$type][$key][$field][$locale]) || blank($edit['text'])
                || ! in_array($field, ['labels', 'descriptions'], true)
                || ! in_array($edit['reason'], ['source_correction', 'terminology'], true)) {
                throw new RuntimeException("Invalid correction for {$key}.");
            }
            $terms[$type][$key][$field][$locale] = $edit['text'];
            $originalHashes[$type][$key][$field][$locale] = $edit['original_sha256'];
            $count++;
        }
        if ($count !== ($expected['rows'] ?? null)) {
            throw new RuntimeException('Incomplete ESCO editorial corrections.');
        }

        return new self($terms, $originalHashes);
    }

    /** @return array<string,array<string,string>> */
    public function take(string $type, array $row): array
    {
        $key = $type === 'skills' ? Str::afterLast($row['uri'], '/') : $row['code'];
        $labels = $this->terms[$type][$key] ?? [];
        unset($this->terms[$type][$key]);
        foreach ($labels as $field => $translations) {
            foreach ($translations as $locale => $value) {
                $source = $row[$field][$locale] ?? null;
                $expected = $this->originalHashes[$type][$key][$field][$locale] ?? null;
                if ($expected === null && blank($source)) {
                    continue;
                }
                if ($expected === null || blank($source) || ! hash_equals($expected, hash('sha256', $source)) || $source === $value) {
                    throw new RuntimeException("Unverified ESCO change for {$key} {$field} {$locale}.");
                }
            }
        }

        return $labels;
    }

    public function assertComplete(): void
    {
        if (array_filter($this->terms) !== []) {
            throw new RuntimeException('An editorial translation references an unknown concept.');
        }
    }
}
