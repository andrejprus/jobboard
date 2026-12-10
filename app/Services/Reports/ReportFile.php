<?php

namespace App\Services\Reports;

use App\Services\Localization\ManagedLanguage;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;
use ZipArchive;

final class ReportFile
{
    public static function spreadsheet(array $rows, string $title, string $locale): void
    {
        $path = tempnam(sys_get_temp_dir(), 'recruitment-report-');
        if ($path === false) {
            throw new RuntimeException(__('reports.errors.allocate', [], $locale));
        }

        try {
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException(__('reports.errors.create_spreadsheet', [], $locale));
            }

            $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'</Types>');
            $package = 'http://schemas.openxmlformats.org/package/2006/relationships';
            $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $spreadsheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $archive->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="'.$package.'">'
                .'<Relationship Id="rId1" Type="'.$office.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="'.$spreadsheet.'" xmlns:r="'.$office.'">'
                .'<sheets><sheet name="'.self::sheetName($title).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="'.$package.'">'
                .'<Relationship Id="rId1" Type="'.$office.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

            $sheet = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="'.$spreadsheet.'"><sheetData>';
            foreach ($rows as $index => $row) {
                $sheet .= '<row r="'.($index + 1).'">';
                foreach ($row as $value) {
                    $sheet .= is_int($value) || is_float($value)
                        ? '<c><v>'.$value.'</v></c>'
                        : '<c t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED, 'UTF-8').'</t></is></c>';
                }
                $sheet .= '</row>';
            }
            $archive->addFromString('xl/worksheets/sheet1.xml', $sheet.'</sheetData></worksheet>');
            if (! $archive->close()) {
                throw new RuntimeException(__('reports.errors.finish_spreadsheet', [], $locale));
            }

            readfile($path);
        } finally {
            unlink($path);
        }
    }

    public static function pdf(array $rows): string
    {
        $title = __('reports.title');
        $lines = array_map(static fn (array $row): string => implode('  |  ', $row), $rows);
        if (preg_match('/[^\x00-\x7f]/', $title.implode('', $lines))
            || strlen($title) > 80 || array_filter($lines, static fn (string $line): bool => strlen($line) > 105)) {
            return self::unicodePdf($title, $rows);
        }

        $pages = array_chunk($lines, 45);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $children = [];
        foreach ($pages as $page) {
            $pageId = count($objects) + 1;
            $streamId = $pageId + 1;
            $children[] = $pageId.' 0 R';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$streamId.' 0 R >>';
            $stream = 'BT /F1 17 Tf 40 803 Td ('.self::pdfText($title).") Tj /F1 10 Tf 15 TL 0 -25 Td\n";
            foreach ($page as $line) {
                $stream .= '('.self::pdfText($line).") Tj T*\n";
            }
            $stream .= 'ET';
            $objects[$streamId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
        }

        $objects[2] = '<< /Type /Pages /Count '.count($pages).' /Kids ['.implode(' ', $children).'] >>';
        $content = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($content);
            $content .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($content);
        $content .= "xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $content .= sprintf("%010d 00000 n \n", $offset);
        }

        return $content."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    private static function sheetName(string $title): string
    {
        // Excel reserves these characters and limits worksheet names to 31 UTF-16 code units.
        $name = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', $title));
        $name = mb_strcut(mb_convert_encoding($name, 'UTF-16LE', 'UTF-8'), 0, 62, 'UTF-16LE');

        return htmlspecialchars(mb_convert_encoding($name, 'UTF-8', 'UTF-16LE') ?: '1', ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED, 'UTF-8');
    }

    private static function pdfText(string $text): string
    {
        return strtr(preg_replace('/[\x00-\x1f]/', ' ', $text) ?? '', ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private static function unicodePdf(string $title, array $rows): string
    {
        $direction = ManagedLanguage::direction(app()->getLocale());
        $content = '';
        foreach ($rows as $row) {
            $cells = array_map(static fn ($value): string => '<td>'.e((string) $value).'</td>', $row);
            $content .= '<tr>'.implode('', $cells).'</tr>';
        }

        $renderer = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]));
        $renderer->setPaper('A4');
        $renderer->loadHtml('<!doctype html><html dir="'.$direction.'"><meta charset="utf-8"><title>'.e($title)
            .'</title><style>body{font-family:DejaVu Sans,sans-serif;direction:'.$direction.'}table{width:100%;border-collapse:collapse;'
            .'table-layout:fixed}td{border:1px solid #cbd5e1;padding:5px;overflow-wrap:break-word}</style><h1>'.e($title)
            .'</h1><table>'.$content.'</table></html>', 'UTF-8');
        $renderer->render();

        return $renderer->output();
    }
}
