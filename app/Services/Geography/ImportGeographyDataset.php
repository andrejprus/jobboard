<?php

namespace App\Services\Geography;

use App\Rules\Geography\ValidCountryCode;
use Generator;
use JsonException;
use RuntimeException;

final class ImportGeographyDataset
{
    private readonly string $path;

    private readonly array $manifest;

    private ?array $countries = null;

    private array $report = [];

    public function __construct(?string $path)
    {
        $resolved = realpath($path ?? config('geography.dataset_path', database_path('data/geography')));
        if ($resolved === false || ! is_dir($resolved)) {
            throw new RuntimeException('Geography dataset directory does not exist.');
        }

        $this->path = $resolved;
        $manifest = $this->json($this->read('manifest.json'), 'manifest.json');
        if (! is_array($manifest['files'] ?? null) || ! is_string($manifest['version'] ?? null)) {
            throw new RuntimeException('Geography manifest must declare its version and file checksums.');
        }

        $this->manifest = $manifest;
    }

    public function countries(): array
    {
        if ($this->countries !== null) {
            return $this->countries;
        }

        $countries = [];
        foreach ($this->rows('countries.json') as $row) {
            $code = $row['code'] ?? null;
            if (! is_string($code) || ! preg_match('/^[A-Z]{2}$/D', $code)
                || ! ValidCountryCode::allows($code) || isset($countries[$code])) {
                throw new RuntimeException('Geography dataset contains an invalid or duplicate country code.');
            }
            $countries[$code] = $row;
        }
        if ($countries === []) {
            throw new RuntimeException('Geography dataset contains no countries.');
        }

        return $this->countries = $countries;
    }

    public function regions(string $country): Generator
    {
        yield from $this->rows($country.'/regions.json');
    }

    public function cities(string $country): Generator
    {
        $jsonl = $country.'/cities.jsonl';
        $json = $country.'/cities.json';
        if (isset($this->manifest['files'][$jsonl], $this->manifest['files'][$json])) {
            throw new RuntimeException("Geography manifest specifies two city files for {$country}.");
        }

        yield from $this->rows(isset($this->manifest['files'][$jsonl]) ? $jsonl : $json);
    }

    public function resetReport(): void
    {
        $this->report = [];
        foreach (array_keys($this->countries()) as $code) {
            $coverage = $this->manifest['coverage'][$code] ?? [];
            $this->report[$code] = [
                'countries' => $this->blankCounts(),
                'regions' => $this->blankCounts(),
                'cities' => $this->blankCounts(),
                'types' => [],
                'translations' => 0,
                'corrected_links' => 0,
                'source_corrected_links' => $coverage['corrected_links'] ?? 0,
                'skipped' => $coverage['skipped'] ?? 0,
                'duplicates' => $coverage['duplicates'] ?? 0,
            ];
        }
    }

    public function report(): array
    {
        return $this->report;
    }

    public function count(string $code, string $table, string $change, array $row, bool $corrected): void
    {
        $this->report[$code][$table][$change]++;
        $this->report[$code]['translations'] += count(json_decode($row['labels'], true, flags: JSON_THROW_ON_ERROR));
        if ($table === 'cities') {
            $type = $row['type'];
            $this->report[$code]['types'][$type] = ($this->report[$code]['types'][$type] ?? 0) + 1;
            $this->report[$code]['corrected_links'] += (int) $corrected;
        }
    }

    private function blankCounts(): array
    {
        return ['inserted' => 0, 'updated' => 0, 'unchanged' => 0];
    }

    private function rows(string $relative): Generator
    {
        $metadata = $this->manifest['files'][$relative] ?? null;
        if (! is_int($metadata['records'] ?? null) || $metadata['records'] < 0
            || ! is_string($metadata['sha256'] ?? null) || ! preg_match('/^[0-9a-f]{64}$/D', $metadata['sha256'])) {
            throw new RuntimeException("Geography manifest has missing or invalid metadata for {$relative}.");
        }

        $path = $this->file($relative);
        $count = 0;
        if (str_ends_with($relative, '.jsonl')) {
            $file = fopen($path, 'rb');
            if ($file === false) {
                throw new RuntimeException("Unable to read geography file {$relative}.");
            }

            try {
                $hash = hash_init('sha256');
                while (($line = fgets($file)) !== false) {
                    hash_update($hash, $line);
                    $count++;
                    $row = $this->json($line, "{$relative}:{$count}");
                    yield $this->record($row, $relative);
                }
                $checksum = hash_final($hash);
            } finally {
                fclose($file);
            }
        } else {
            $raw = $this->read($relative);
            $checksum = hash('sha256', $raw);
            $rows = $this->json($raw, $relative);
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new RuntimeException("Expected a JSON record list in {$relative}.");
            }
            $count = count($rows);
            foreach ($rows as $row) {
                yield $this->record($row, $relative);
            }
        }

        if (! hash_equals($metadata['sha256'], $checksum) || $count !== $metadata['records']) {
            throw new RuntimeException("Geography file checksum or record count mismatch: {$relative}.");
        }
    }

    private function json(string $raw, string $file): mixed
    {
        try {
            return json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Invalid geography JSON or checksum in {$file}: {$exception->getMessage()}", previous: $exception);
        }
    }

    private function record(mixed $row, string $relative): array
    {
        if (! is_array($row) || array_is_list($row)) {
            throw new RuntimeException("Expected a geography record object in {$relative}.");
        }

        return $row;
    }

    private function read(string $relative): string
    {
        $content = file_get_contents($this->file($relative));
        if ($content === false) {
            throw new RuntimeException("Unable to read geography file {$relative}.");
        }

        return $content;
    }

    private function file(string $relative): string
    {
        $path = realpath($this->path.'/'.$relative);
        if ($path === false || ! str_starts_with($path, $this->path.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            throw new RuntimeException("Missing geography file {$relative}.");
        }

        return $path;
    }
}
