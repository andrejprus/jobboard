<?php

namespace App\Rules\Messaging;

use DOMDocument;
use ZipArchive;

final class TabularAttachment
{
    public static function text(string $path, bool $csv): bool
    {
        $contents = file_get_contents($path);
        if (! is_string($contents) || $contents === '' || ! mb_check_encoding($contents, 'UTF-8')
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $contents)) {
            return false;
        }
        if (! $csv) {
            return true;
        }

        $file = fopen($path, 'rb');
        if ($file === false) {
            return false;
        }
        try {
            // Validate both common delimiters. Reject active spreadsheet expressions.
            foreach ([',', ';'] as $delimiter) {
                rewind($file);
                while (($row = fgetcsv($file, separator: $delimiter, escape: '')) !== false) {
                    foreach ($row as $value) {
                        $cell = ltrim((string) $value, "\xEF\xBB\xBF\t\r\n ");
                        if (preg_match('/^[=+\-@]/', $cell) && ! is_numeric($cell)) {
                            return false;
                        }
                    }
                }
            }

            return true;
        } finally {
            fclose($file);
        }
    }

    public static function workbook(string $path): bool
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            if ($archive->numFiles > 512 || $archive->locateName('xl/workbook.xml') === false) {
                return false;
            }
            $expanded = 0;
            $sheets = 0;
            $spreadsheet = false;
            $seen = [];
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                $name = $entry['name'] ?? '';
                if ($name === '' || isset($seen[$name]) || strlen($name) > 255 || str_contains($name, '\\') || str_starts_with($name, '/')
                    || in_array('..', explode('/', $name), true) || ($entry['encryption_method'] ?? 0) !== ZipArchive::EM_NONE
                    || preg_match('~(?:^|/)(?:vba[^/]*|embeddings|activeX|macros|externalLinks|connections)(?:[./]|$)~i', $name)) {
                    return false;
                }
                $seen[$name] = true;
                $expanded += $entry['size'];
                if ($expanded > 32 * 1024 * 1024 || $entry['size'] > 8 * 1024 * 1024) {
                    return false;
                }
                if (! str_ends_with($name, '.xml') && ! str_ends_with($name, '.rels')) {
                    continue;
                }

                $xml = $archive->getFromIndex($index);
                $document = new DOMDocument;
                if (! is_string($xml) || $xml === '' || ! @$document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
                    return false;
                }
                if (str_ends_with($name, '.rels')) {
                    foreach ($document->getElementsByTagNameNS('*', 'Relationship') as $relation) {
                        if (strcasecmp($relation->getAttribute('TargetMode'), 'External') === 0) {
                            return false;
                        }
                    }
                }
                if ($name === '[Content_Types].xml') {
                    foreach ($document->getElementsByTagNameNS('*', 'Override') as $type) {
                        if ($type->getAttribute('PartName') === '/xl/workbook.xml'
                            && $type->getAttribute('ContentType') === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml') {
                            $spreadsheet = true;
                        }
                    }
                }
                if (preg_match('~^xl/worksheets/[^/]+\.xml$~', $name)) {
                    if ($document->documentElement?->localName !== 'worksheet' || $document->getElementsByTagNameNS('*', 'f')->length > 0) {
                        return false;
                    }
                    $sheets++;
                }
            }

            return $spreadsheet && $sheets > 0;
        } finally {
            $archive->close();
        }
    }
}
