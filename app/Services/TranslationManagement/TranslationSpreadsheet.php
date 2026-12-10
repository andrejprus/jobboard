<?php

namespace App\Services\TranslationManagement;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use XMLWriter;
use ZipArchive;

final class TranslationSpreadsheet
{
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const TYPES_NS = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private const WORKBOOK = 'xl/workbook.xml';

    private const WORKBOOK_RELS = 'xl/_rels/workbook.xml.rels';

    private const SHARED_STRINGS = 'xl/sharedStrings.xml';

    private const DEFAULT_SHEET = 'xl/worksheets/sheet1.xml';

    private const MAX_MEMBERS = 48;

    /** @param list<string> $header @return list<array{string, string}> */
    public function read(string $path, array $header, int $maxBytes): array
    {
        $parts = $this->readParts($path, $maxBytes);
        $workbook = $this->xpath($parts[self::WORKBOOK] ?? '', self::SHEET_NS);
        $sheets = $workbook->query('/x:workbook/x:sheets/x:sheet');
        $sheet = $sheets === false ? null : $sheets->item(0);
        if (! $sheet instanceof DOMElement || $sheets->length !== 1) {
            $this->invalid();
        }

        $sheetId = $sheet->getAttributeNS(self::REL_NS, 'id');
        $relationships = $this->xpath($parts[self::WORKBOOK_RELS] ?? '', self::PACKAGE_NS);
        $nodes = $relationships->query('/x:Relationships/x:Relationship');
        if ($nodes === false || $sheetId === '') {
            $this->invalid();
        }
        $worksheetPath = null;
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement || $node->getAttribute('TargetMode') === 'External') {
                $this->invalid();
            }
            if ($node->getAttribute('Id') === $sheetId && $node->getAttribute('Type') === self::REL_NS.'/worksheet') {
                $target = $node->getAttribute('Target');
                if ($worksheetPath !== null || ! preg_match('~\A(?:/xl/)?(worksheets/sheet[1-9][0-9]*\.xml)\z~', $target, $name)) {
                    $this->invalid();
                }
                $worksheetPath = 'xl/'.$name[1];
            }
        }
        if ($worksheetPath === null || ! isset($parts[$worksheetPath])) {
            $this->invalid();
        }

        $shared = [];
        if (isset($parts[self::SHARED_STRINGS])) {
            $strings = $this->xpath($parts[self::SHARED_STRINGS], self::SHEET_NS);
            foreach ($strings->query('/x:sst/x:si') ?: [] as $string) {
                $shared[] = $this->cellText($strings, $string);
            }
        }

        $worksheet = $this->xpath($parts[$worksheetPath], self::SHEET_NS);
        $formulas = $worksheet->query('//x:f');
        $rows = $worksheet->query('/x:worksheet/x:sheetData/x:row');
        if ($formulas === false || $formulas->length !== 0 || $rows === false
            || $rows->length > TranslationQuality::MAX_IMPORT_ENTRIES + 1) {
            $this->invalid();
        }

        $pairs = [];
        $previousRow = 0;
        foreach ($rows as $row) {
            $number = $row instanceof DOMElement ? $row->getAttribute('r') : '';
            if (! ctype_digit($number) || strlen($number) > 7 || (int) $number <= $previousRow) {
                $this->invalid();
            }
            $previousRow = (int) $number;
            $columns = [];
            foreach ($worksheet->query('x:c', $row) ?: [] as $cell) {
                if (! $cell instanceof DOMElement || ! preg_match('/\A([AB])([1-9][0-9]*)\z/', $cell->getAttribute('r'), $address)
                    || $address[2] !== $number || isset($columns[$address[1]])) {
                    $this->invalid();
                }
                $columns[$address[1]] = $this->stringValue($worksheet, $cell, $shared);
            }
            if ($columns === []) {
                continue;
            }
            if (! isset($columns['A'], $columns['B'])) {
                $this->invalid();
            }
            $pairs[] = [$columns['A'], $columns['B']];
        }
        if (array_shift($pairs) !== $header) {
            $this->invalid();
        }

        return $pairs;
    }

    /** @param list<string> $header @param array<string, string> $entries @return array<string, string> */
    public function parts(array $header, array $entries): array
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', self::SHEET_NS);
        $xml->startElement('sheetData');
        $this->row($xml, 1, $header[0], $header[1]);
        $position = 2;
        foreach ($entries as $key => $text) {
            $this->row($xml, $position++, $key, $text);
        }
        $xml->endDocument();
        $title = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', __('runtime.translation_export.sheet')));
        $title = mb_strcut(mb_convert_encoding($title, 'UTF-16LE', 'UTF-8'), 0, 62, 'UTF-16LE');
        $title = htmlspecialchars(mb_convert_encoding($title, 'UTF-8', 'UTF-16LE') ?: '1', ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED, 'UTF-8');

        return [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Types xmlns="'.self::TYPES_NS.'">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/'.self::WORKBOOK.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/'.self::DEFAULT_SHEET.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'</Types>',
            '_rels/.rels' => $this->relationships('officeDocument', self::WORKBOOK),
            self::WORKBOOK => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="'.self::SHEET_NS.'" xmlns:r="'.self::REL_NS.'">'
                .'<sheets><sheet name="'.$title.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            self::WORKBOOK_RELS => $this->relationships('worksheet', 'worksheets/sheet1.xml'),
            self::DEFAULT_SHEET => $xml->outputMemory(),
        ];
    }

    private function relationships(string $type, string $target): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="'.self::PACKAGE_NS.'">'
            .'<Relationship Id="rId1" Type="'.self::REL_NS.'/'.$type.'" Target="'.$target.'"/>'
            .'</Relationships>';
    }

    private function row(XMLWriter $xml, int $number, string $key, string $text): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $number);
        foreach (['A' => $key, 'B' => $text] as $column => $value) {
            $xml->startElement('c');
            $xml->writeAttribute('r', $column.$number);
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text($value);
            $xml->endElement();
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();
    }

    /** @param list<string> $shared */
    private function stringValue(DOMXPath $sheet, DOMElement $cell, array $shared): string
    {
        if ($cell->getAttribute('t') === 'inlineStr') {
            $inline = $sheet->query('x:is', $cell);
            $item = $inline === false ? null : $inline->item(0);
            if ($item === null || $inline->length !== 1) {
                $this->invalid();
            }

            return $this->cellText($sheet, $item);
        }

        $value = $sheet->query('x:v', $cell);
        $item = $value === false ? null : $value->item(0);
        $index = $item->textContent ?? '';
        if ($cell->getAttribute('t') !== 's' || $item === null || $value->length !== 1 || ! ctype_digit($index)
            || strlen($index) > 8 || ! isset($shared[(int) $index])) {
            $this->invalid();
        }

        return $shared[(int) $index];
    }

    private function cellText(DOMXPath $xpath, DOMNode $cell): string
    {
        $text = '';
        foreach ($xpath->query('x:t | x:r/x:t', $cell) ?: [] as $node) {
            $text .= $node->textContent;
        }

        return $text;
    }

    /** @return array<string, string> */
    private function readParts(string $path, int $maxBytes): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $this->invalid();
        }

        try {
            if ($archive->numFiles > self::MAX_MEMBERS) {
                $this->invalid();
            }

            $bytes = 0;
            $parts = [];
            for ($entry = 0; $entry < $archive->numFiles; $entry++) {
                $member = $archive->statIndex($entry);
                if ($member === false || ($bytes += $member['size']) > $maxBytes || ! $this->validPartPath($member['name'])) {
                    $this->invalid();
                }
                $name = $member['name'];
                if (! in_array($name, [self::WORKBOOK, self::WORKBOOK_RELS, self::SHARED_STRINGS], true)
                    && ! preg_match('~\Axl/worksheets/sheet[1-9][0-9]*\.xml\z~', $name)) {
                    continue;
                }
                $content = $archive->getFromIndex($entry, $member['size'] + 1);
                if ($content === false || strlen($content) !== $member['size'] || isset($parts[$name])) {
                    $this->invalid();
                }
                $parts[$name] = $content;
            }

            return $parts;
        } finally {
            $archive->close();
        }
    }

    private function validPartPath(string $path): bool
    {
        return preg_match('~\A[A-Za-z0-9_.\[\]-]+(?:/[A-Za-z0-9_.\[\]-]+)*/?\z~', $path) === 1
            && array_intersect(['.', '..'], explode('/', $path)) === [];
    }

    private function xpath(string $source, string $namespace): DOMXPath
    {
        $xml = new DOMDocument;
        if ($source === '' || ! mb_check_encoding($source, 'UTF-8') || str_contains($source, "\0")
            || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $source) === 1
            || ! $xml->loadXML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $xml->doctype !== null) {
            $this->invalid();
        }
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('x', $namespace);

        return $xpath;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => [__('translations.errors.import_invalid')]]);
    }
}
