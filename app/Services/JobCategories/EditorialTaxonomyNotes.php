<?php

namespace App\Services\JobCategories;

use Illuminate\Support\LazyCollection;
use RuntimeException;
use SplFileObject;

/** Editor-authored summaries are independent of official ESCO records. */
final readonly class EditorialTaxonomyNotes
{
    /** @param array<string,array{language:string,rows:int,status:string,sha256:string}> $files */
    private function __construct(private string $base, private array $files) {}

    public static function open(?string $base = null): self
    {
        $base ??= database_path('data/occupations/translations/notes');
        $manifest = json_decode(file_get_contents($base.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['schema'] ?? null) !== 1 || ($manifest['source'] ?? null) !== 'JobBoard' || empty($manifest['files'])) {
            throw new RuntimeException('Invalid taxonomy notes manifest.');
        }
        foreach ($manifest['files'] as $name => $record) {
            if (! preg_match('~^([a-zA-Z0-9_-]+)/(?:directions|industries|occupations)-\d+\.tsv$~D', $name, $match)
                || $record['language'] !== $match[1] || $record['status'] !== 'editorial'
                || ! is_file($base.'/'.$name) || ! hash_equals($record['sha256'], hash_file('sha256', $base.'/'.$name))) {
                throw new RuntimeException("Invalid taxonomy notes file {$name}.");
            }
        }

        return new self($base, $manifest['files']);
    }

    /** @return LazyCollection<int,array{kind:string,code:string,translations:array<string,string>}> */
    public function records(?string $locale = null): LazyCollection
    {
        return LazyCollection::make(function () use ($locale) {
            $groups = $seen = [];
            foreach ($this->files as $name => $record) {
                if ($locale === null || $record['language'] === $locale) {
                    $groups[basename($name)][$name] = $record;
                }
            }
            foreach ($groups as $files) {
                $block = [];
                foreach ($files as $name => $metadata) {
                    $count = 0;
                    $file = new SplFileObject($this->base.'/'.$name, 'rb');
                    $file->setFlags(SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
                    foreach ($file as $line) {
                        $parts = explode("\t", $line);
                        if (count($parts) !== 2 || isset($seen[$parts[0]]) || isset($block[$parts[0]]['translations'][$metadata['language']]) || ! preg_match(
                            '/^(categories|subcategories|professions|skills|certifications|positions|industries):([a-zA-Z0-9_-]+)$/D', $parts[0], $key
                        ) || blank($parts[1]) || mb_strlen($parts[1]) > 1250 || ! str_ends_with($parts[1], '.')) {
                            throw new RuntimeException("Invalid taxonomy note in {$name}.");
                        }
                        $count++;
                        $block[$parts[0]]['kind'] = $key[1];
                        $block[$parts[0]]['code'] = $key[2];
                        $block[$parts[0]]['translations'][$metadata['language']] = $parts[1];
                    }
                    if ($count !== $metadata['rows']) {
                        throw new RuntimeException("Incorrect taxonomy notes count for {$name}.");
                    }
                }
                foreach ($block as $id => $entry) {
                    if (count($entry['translations']) !== count($files)) {
                        throw new RuntimeException("Incomplete language set for {$id}.");
                    }
                    $seen[$id] = true;
                    yield $entry;
                }
            }
        });
    }
}
