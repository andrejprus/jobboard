<?php

namespace App\Support\Settings;

use Generator;
use RuntimeException;

final class EscoDataset
{
    /** @param array{version: string, files: array<string, array{rows: int, sha256: string, scheme: string}>} $manifest */
    private function __construct(private readonly string $directory, private readonly array $manifest) {}

    public static function open(string $directory): self
    {
        $manifest = json_decode(file_get_contents($directory.'/esco-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        if (! preg_match('/^v[0-9]+\.[0-9]+\.[0-9]+$/D', $manifest['version'] ?? '')) {
            throw new RuntimeException('Invalid ESCO release version.');
        }
        foreach (['occupations', 'skills', 'isco', 'nace'] as $name) {
            $entry = $manifest['files'][$name] ?? [];
            $path = $directory.'/'.$name.'.jsonl.gz';
            if (! is_file($path) || ($entry['rows'] ?? 0) < 1 || hash_file('sha256', $path) !== ($entry['sha256'] ?? null)) {
                throw new RuntimeException("Invalid checksum or manifest for {$name}.");
            }
        }

        return new self($directory, $manifest);
    }

    public function version(): string
    {
        return $this->manifest['version'];
    }

    /** @return array<string,int> */
    public function totals(): array
    {
        return array_map(static fn (array $file): int => $file['rows'], $this->manifest['files']);
    }

    public function checksum(): string
    {
        return hash('sha256', implode('|', array_column($this->manifest['files'], 'sha256')));
    }

    /** @return Generator<int,array<string,mixed>> */
    public function records(string $name): Generator
    {
        if (! in_array($name, ['occupations', 'skills', 'isco', 'nace'], true)) {
            throw new RuntimeException('Invalid ESCO resource.');
        }
        $path = $this->directory.'/'.$name.'.jsonl.gz';
        $archive = gzopen($path, 'rb');
        if ($archive === false) {
            throw new RuntimeException("Cannot read {$name}.");
        }

        $count = 0;
        $seen = [];
        try {
            while (($line = gzgets($archive, 1048576)) !== false) {
                $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                $uri = $record['uri'] ?? '';
                if (! str_starts_with($uri, 'http://data.europa.eu/') || isset($seen[$uri]) || trim($record['labels']['en'] ?? '') === '') {
                    throw new RuntimeException("Invalid or duplicate concept {$name} at row ".($count + 1));
                }
                $seen[$uri] = true;
                $count++;

                if ($name !== 'occupations' || str_starts_with($uri, 'http://data.europa.eu/esco/occupation/')) {
                    yield $record;
                }
            }
        } finally {
            gzclose($archive);
        }
        if ($count !== $this->manifest['files'][$name]['rows']) {
            throw new RuntimeException("Incomplete {$name} dataset.");
        }
    }
}
