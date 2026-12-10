<?php

namespace App\Services\TranslationManagement;

use App\Actions\TranslationManagement\ImportTranslationDrafts;
use App\Data\TranslationManagement\TranslationImportData;
use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Models\Users\User;
use App\Queries\TranslationManagement\TranslationEntries;
use App\Services\Localization\TranslationAccess;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Generator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use stdClass;
use ZipArchive;

final class TranslationExchange
{
    public const MAX_INPUT_KIB = 2048;

    public const MAX_COLUMN_NAME_LENGTH = 120;

    public const JSON_FORMAT = 'json';

    private const MAX_INPUT_BYTES = self::MAX_INPUT_KIB * 1024;

    private const XLIFF_NS = 'urn:oasis:names:tc:xliff:document:2.0';

    private const CSV_HEADER = ['key', 'text'];

    private const CSV_FIELD = '"(?:[^"]++|"")*+"|[^",\r\n]*+';

    private const MAX_CSV_COLUMNS = 40;

    public function __construct(
        private readonly ImportTranslationDrafts $drafts,
        private readonly TranslationEntries $entries,
        private readonly TranslationCatalog $catalog,
        private readonly TranslationSpreadsheet $spreadsheet,
    ) {}

    /** @return TranslationExchangeFormat|'json'|null */
    public static function localFileFormat(string $path, ?string $option): TranslationExchangeFormat|string|null
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $requested = $option === null ? $extension : strtolower($option);
        $extension = $extension === 'xlf' ? TranslationExchangeFormat::Xliff->value : $extension;
        $requested = $requested === 'xlf' ? TranslationExchangeFormat::Xliff->value : $requested;
        if ($extension !== '' && $extension !== $requested) {
            return null;
        }

        return $requested === self::JSON_FORMAT ? self::JSON_FORMAT : TranslationExchangeFormat::tryFrom($requested);
    }

    /** @return array{dry_run: bool, valid: int, invalid: int, imported: int, issues: array<string, list<string>>} */
    public function import(
        User $actor,
        string $locale,
        TranslationExchangeFormat $format,
        string $path,
        bool $dryRun,
        ?string $keyColumn = null,
        ?string $textColumn = null,
    ): array {
        $this->authorizeImport($actor, $locale);
        if (($keyColumn === null) !== ($textColumn === null) || ($keyColumn !== null && $format !== TranslationExchangeFormat::Csv)) {
            $this->invalid();
        }
        $entries = match ($format) {
            TranslationExchangeFormat::Csv => $this->parseCsv($this->readText($path), $keyColumn, $textColumn),
            TranslationExchangeFormat::Xlsx => $this->parseXlsx($path),
            TranslationExchangeFormat::Xliff => $this->parseXliff($this->readText($path), $locale),
            TranslationExchangeFormat::Zip => $this->parseZip($path, $locale),
        };

        return $this->importDrafts($actor, $locale, $dryRun, $entries);
    }

    /** @return array{dry_run: bool, valid: int, invalid: int, imported: int, issues: array<string, list<string>>} */
    public function importJson(User $actor, string $locale, string $path, bool $dryRun): array
    {
        $this->authorizeImport($actor, $locale);

        return $this->importDrafts($actor, $locale, $dryRun, $this->parseJsonObject($this->readText($path)));
    }

    private function authorizeImport(User $actor, string $locale): void
    {
        Gate::forUser($actor)->authorize(TranslationPermission::Import->value);
        TranslationAccess::assert($actor, $locale);
    }

    /** @param array<string, string> $entries @return array{dry_run: bool, valid: int, invalid: int, imported: int, issues: array<string, list<string>>} */
    private function importDrafts(User $actor, string $locale, bool $dryRun, array $entries): array
    {
        if ($entries === []) {
            $this->invalid();
        }

        return $this->drafts->handle($actor, new TranslationImportData($locale, $entries, $dryRun));
    }

    /** @return array{contents: string, pages: int} */
    public function export(User $actor, string $locale, TranslationExchangeFormat $format, ?string $group, ?int $page): array
    {
        [$entries, $pages] = $this->exportEntries($actor, $locale, $group, $page);

        return [
            'contents' => match ($format) {
                TranslationExchangeFormat::Csv => $this->writeCsv($entries),
                TranslationExchangeFormat::Xlsx => $this->writeZip($this->spreadsheet->parts(self::CSV_HEADER, $entries)),
                TranslationExchangeFormat::Xliff => $this->writeXliff($entries, $locale),
                TranslationExchangeFormat::Zip => $this->writeZip([
                    $locale.'.json' => json_encode((object) $entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]),
            },
            'pages' => $pages,
        ];
    }

    /** @return array{contents: string, pages: int} */
    public function exportJson(User $actor, string $locale, ?string $group, ?int $page): array
    {
        [$entries, $pages] = $this->exportEntries($actor, $locale, $group, $page);

        return [
            'contents' => json_encode((object) $entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL,
            'pages' => $pages,
        ];
    }

    /** @return array{array<string, string>, int} */
    private function exportEntries(User $actor, string $locale, ?string $group, ?int $page): array
    {
        Gate::forUser($actor)->authorize(TranslationPermission::Export->value);
        $entries = $this->entries->export($actor, $locale)['entries'];
        if ($group !== null) {
            $entries = array_filter($entries, static fn (string $key): bool => TranslationCatalog::groupOf($key) === $group, ARRAY_FILTER_USE_KEY);
        }
        $pageSize = TranslationQuality::MAX_IMPORT_ENTRIES;
        $pages = max(1, (int) ceil(count($entries) / $pageSize));
        if ($page !== null) {
            $entries = array_slice($entries, ($page - 1) * $pageSize, $pageSize, true);
        }

        return [$entries, $pages];
    }

    /** @return array<string, string> */
    private function parseCsv(string $contents, ?string $keyColumn, ?string $textColumn): array
    {
        $records = $this->csvRecords($contents);
        if (! $records->valid()) {
            $this->invalid();
        }
        $header = $records->current();

        if ($keyColumn === null || $textColumn === null) {
            if ($header !== self::CSV_HEADER) {
                $this->invalid();
            }
            [$keyColumn, $textColumn] = self::CSV_HEADER;
        } elseif ($keyColumn === $textColumn || count(array_unique($header, SORT_STRING)) !== count($header)
            || array_any($header, static fn (string $name): bool => trim($name) === '' || mb_strlen($name) > self::MAX_COLUMN_NAME_LENGTH
                || preg_match('/[\x00-\x1f\x7f]/', $name) !== 0)) {
            $this->invalid();
        }
        $keyIndex = array_search($keyColumn, $header, true);
        $textIndex = array_search($textColumn, $header, true);
        if ($keyIndex === false || $textIndex === false) {
            $this->invalid();
        }

        $records->next();
        $entries = [];
        while ($records->valid()) {
            $row = $records->current();
            if (count($row) !== count($header)) {
                $this->invalid();
            }
            $this->addEntry($entries, $row[$keyIndex], $row[$textIndex]);
            $records->next();
        }

        return $entries;
    }

    /** @return Generator<int, list<string>> */
    private function csvRecords(string $contents): Generator
    {
        $pattern = '~\G('.self::CSV_FIELD.')(,|\r\n|[\r\n]|\z)~';
        $offset = 0;
        while ($offset < strlen($contents)) {
            if (preg_match('~\G(?:\r\n|[\r\n])~', $contents, $newline, offset: $offset) === 1) {
                $offset += strlen($newline[0]);

                continue;
            }
            $row = [];
            do {
                if (count($row) >= self::MAX_CSV_COLUMNS || preg_match($pattern, $contents, $cell, offset: $offset) !== 1) {
                    $this->invalid();
                }
                $row[] = $this->decodeCsvField($cell[1]);
                $offset += strlen($cell[0]);
            } while ($cell[2] === ',');

            yield $row;
        }
    }

    /** @param array<string, string> $entries */
    private function writeCsv(array $entries): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to allocate a CSV stream.');
        }

        try {
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, self::CSV_HEADER, escape: '', eol: "\r\n");
            foreach ($entries as $key => $text) {
                fputcsv($stream, [$this->protectCsvField($key), $this->protectCsvField($text)], escape: '', eol: "\r\n");
            }
            rewind($stream);

            return stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    private function decodeCsvField(string $field): string
    {
        $field = str_starts_with($field, '"') ? str_replace('""', '"', substr($field, 1, -1)) : $field;
        $raw = substr($field, 1);

        return str_starts_with($field, "'") && $this->protectCsvField($raw) === $field ? $raw : $field;
    }

    private function protectCsvField(string $field): string
    {
        return str_starts_with($field, "'") || $this->formulaPrefix($field) ? "'".$field : $field;
    }

    private function formulaPrefix(string $text): bool
    {
        return preg_match('/\A(?:[\t\r\n]|[\p{Z}\p{C}]*[=+\-@＝＋－＠])/u', $text) === 1;
    }

    /** @return array<string, string> */
    private function parseXlsx(string $path): array
    {
        $entries = [];
        foreach ($this->spreadsheet->read($path, self::CSV_HEADER, self::MAX_INPUT_BYTES) as [$key, $text]) {
            $this->addEntry($entries, $key, $text);
        }

        return $entries;
    }

    /** @return array<string, string> */
    private function parseXliff(string $xml, string $locale): array
    {
        $document = $this->loadXml($xml);
        $root = $document->documentElement;
        if ($root === null || $root->localName !== 'xliff' || $root->namespaceURI !== self::XLIFF_NS
            || ! in_array($root->getAttribute('version'), ['2.0', '2.1'], true)
            || strcasecmp($root->getAttribute('trgLang'), $locale) !== 0) {
            $this->invalid();
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', self::XLIFF_NS);
        $units = $xpath->query('/x:xliff/x:file//x:unit');
        if ($units === false || $units->length > TranslationQuality::MAX_IMPORT_ENTRIES) {
            $this->invalid();
        }

        $entries = [];
        foreach ($units as $unit) {
            $segments = $xpath->query('x:segment', $unit);
            $targets = $xpath->query('x:segment/x:target', $unit);
            $target = $targets === false ? null : $targets->item(0);
            if ($segments === false || $segments->length !== 1 || $targets === false || $targets->length !== 1
                || ! $unit instanceof DOMElement || ! $target instanceof DOMElement || $target->childElementCount !== 0) {
                $this->invalid();
            }
            $this->addEntry($entries, $unit->getAttribute('id'), $target->textContent);
        }

        return $entries;
    }

    /** @param array<string, string> $entries */
    private function writeXliff(array $entries, string $locale): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(self::XLIFF_NS, 'xliff');
        $root->setAttribute('version', '2.0');
        $root->setAttribute('srcLang', 'en');
        $root->setAttribute('trgLang', $locale);
        $document->appendChild($root);
        $file = $document->createElementNS(self::XLIFF_NS, 'file');
        $file->setAttribute('id', 'jobboard');
        $root->appendChild($file);
        $definitions = $this->catalog->definitions();
        foreach ($entries as $key => $text) {
            $unit = $document->createElementNS(self::XLIFF_NS, 'unit');
            $unit->setAttribute('id', $key);
            $file->appendChild($unit);
            $segment = $document->createElementNS(self::XLIFF_NS, 'segment');
            $unit->appendChild($segment);
            $source = $document->createElementNS(self::XLIFF_NS, 'source');
            $source->appendChild($document->createTextNode($definitions[$key]->sourceText));
            $segment->appendChild($source);
            $target = $document->createElementNS(self::XLIFF_NS, 'target');
            $target->appendChild($document->createTextNode($text));
            $segment->appendChild($target);
        }

        return $document->saveXML() ?: throw new RuntimeException('Unable to generate XLIFF.');
    }

    /** @return array<string, string> */
    private function parseZip(string $path, string $locale): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $this->invalid();
        }

        try {
            $member = $archive->statIndex(0);
            if ($archive->numFiles !== 1 || $member === false || $member['name'] !== $locale.'.json'
                || $member['size'] > self::MAX_INPUT_BYTES) {
                $this->invalid();
            }
            $json = $archive->getFromIndex(0, self::MAX_INPUT_BYTES + 1);
            if ($json === false || strlen($json) > self::MAX_INPUT_BYTES) {
                $this->invalid();
            }

            return $this->parseJsonObject($this->utf8($json));
        } finally {
            $archive->close();
        }
    }

    /** @return array<string, string> */
    private function parseJsonObject(string $json): array
    {
        try {
            $object = json_decode($json, depth: 4, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->invalid();
        }
        if (! $object instanceof stdClass) {
            $this->invalid();
        }

        // json_decode validates syntax but collapses duplicates. Count only complete key tokens in the flat object.
        if (preg_match_all('~"(?:[^"\\\\]++|\\\\.)*+"[ \t\r\n]*(:)?~s', $json, $tokens, PREG_SET_ORDER) === false) {
            $this->invalid();
        }
        $keys = count(array_filter($tokens, static fn (array $token): bool => isset($token[1])));
        $members = get_object_vars($object);
        if (count($members) !== $keys) {
            $this->invalid();
        }

        $entries = [];
        foreach ($members as $key => $text) {
            if (! is_string($key) || ! is_string($text)) {
                $this->invalid();
            }
            $this->addEntry($entries, $key, $text);
        }

        return $entries;
    }

    /** @param array<string, string> $files */
    private function writeZip(array $files): string
    {
        $temporary = tmpfile();
        if ($temporary === false) {
            throw new RuntimeException('Unable to allocate an archive stream.');
        }

        try {
            $path = stream_get_meta_data($temporary)['uri'];
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the translation archive.');
            }
            foreach ($files as $name => $contents) {
                $archive->addFromString($name, $contents);
            }
            if (! $archive->close()) {
                throw new RuntimeException('Unable to write the translation archive.');
            }

            return file_get_contents($path) ?: throw new RuntimeException('Unable to read the generated archive.');
        } finally {
            fclose($temporary);
        }
    }

    private function loadXml(string $xml): DOMDocument
    {
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            $this->invalid();
        }
        $document = new DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            $this->invalid();
        }

        return $document;
    }

    /** @param array<string, string> $entries */
    private function addEntry(array &$entries, string $key, string $text): void
    {
        if (array_key_exists($key, $entries) || count($entries) >= TranslationQuality::MAX_IMPORT_ENTRIES
            || strlen($key) > 160 || mb_strlen($text) > TranslationQuality::MAX_TEXT_LENGTH) {
            $this->invalid();
        }
        $entries[$key] = $text;
    }

    private function readText(string $path): string
    {
        $contents = file_get_contents($path, length: self::MAX_INPUT_BYTES + 1);
        if ($contents === false || strlen($contents) > self::MAX_INPUT_BYTES) {
            $this->invalid();
        }

        return $this->utf8($contents);
    }

    private function utf8(string $contents): string
    {
        if ($contents === '' || ! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            $this->invalid();
        }

        return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => [__('translations.errors.import_invalid')]]);
    }
}
