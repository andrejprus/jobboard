<?php

namespace Database\Seeders\Support;

use App\Enums\Resumes\ResumeTemplate;
use App\Services\Resumes\ResumeDocument;
use App\Support\Media\StudioMedia;
use Closure;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

final class DemoMediaFiles
{
    public static function image(string $scene): UploadedFile
    {
        return new UploadedFile(StudioMedia::path($scene), $scene.'.webp', 'image/webp', null, true);
    }

    public static function pdf(string $title, string $subtitle, string $summary): string
    {
        return ResumeDocument::toPdf([
            'name' => $title, 'headline' => $subtitle,
            'summary' => "DEMONSTRATION SAMPLE · Fictional content, for testing only.\n\n".$summary,
        ], ResumeTemplate::Modern, 'en');
    }

    /** @template T
     * @param  Closure(UploadedFile): T  $consume
     * @return T
     */
    public static function upload(string $bytes, string $name, Closure $consume): mixed
    {
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Unable to allocate a demonstration file.');
        }

        try {
            if (fwrite($file, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Unable to write the demonstration file.');
            }

            return $consume(new UploadedFile(stream_get_meta_data($file)['uri'], $name, null, null, true));
        } finally {
            fclose($file);
        }
    }

    public static function docx(string $title, string $paragraph): string
    {
        $text = static fn (string $value): string => '<w:p><w:r><w:t>'.htmlspecialchars($value, ENT_XML1, 'UTF-8').'</w:t></w:r></w:p>';

        return self::officePackage(
            'word/document.xml',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
            '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                .$text('DEMONSTRATION SAMPLE · '.config('app.name')).$text($title).$text($paragraph).'<w:sectPr/></w:body></w:document>',
        );
    }

    public static function xlsx(): string
    {
        return self::officePackage(
            'xl/workbook.xml',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Demo rubric" sheetId="1" r:id="rId1"/></sheets></workbook>',
            [
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                    .'<row r="1"><c r="A1" t="inlineStr"><is><t>DEMONSTRATION SAMPLE</t></is></c></row>'
                    .'<row r="2"><c r="A2" t="inlineStr"><is><t>Criterion</t></is></c><c r="B2" t="inlineStr"><is><t>Weight</t></is></c></row>'
                    .'<row r="3"><c r="A3" t="inlineStr"><is><t>Access boundaries and tests</t></is></c><c r="B3"><v>5</v></c></row>'
                    .'</sheetData></worksheet>',
            ],
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>',
        );
    }

    /** @param array<string, string> $files */
    private static function officePackage(string $main, string $type, string $body, array $files = [], string $overrides = ''): string
    {
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Unable to allocate a demonstration document.');
        }

        try {
            $path = stream_get_meta_data($file)['uri'];
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the Office package.');
            }
            $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/'.$main.'" ContentType="'.$type.'"/>'.$overrides.'</Types>';
            $files['_rels/.rels'] = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="'.$main.'"/></Relationships>';
            $files[$main] = '<?xml version="1.0" encoding="UTF-8"?>'.$body;
            foreach ($files as $name => $contents) {
                if (! $zip->addFromString($name, $contents)) {
                    $zip->close();
                    throw new RuntimeException('Unable to write the Office package.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('Unable to finish the Office package.');
            }

            return file_get_contents($path) ?: throw new RuntimeException('Unable to read the Office package.');
        } finally {
            fclose($file);
        }
    }

    public static function logo(string $slug): string
    {
        $hash = hash('sha256', $slug, true);
        $palette = [[29, 78, 216], [15, 118, 110], [67, 56, 148], [154, 52, 18], [15, 85, 130]];
        $image = imagecreatetruecolor(512, 512);
        $base = imagecolorallocate($image, ...$palette[ord($hash[0]) % count($palette)]);
        $paper = imagecolorallocate($image, 248, 250, 252);
        $accent = imagecolorallocate($image, 219, 234, 254);
        imagefilledrectangle($image, 0, 0, 511, 511, $base);
        $x = 172 + ord($hash[1]) % 92;
        $y = 140 + ord($hash[2]) % 130;
        imagefilledpolygon($image, [104, 344, $x, 97, 411, $y, 357, 394], $paper);
        imagefilledellipse($image, 305 + ord($hash[3]) % 40, 275, 113, 113, $base);
        imagefilledellipse($image, 318, 276, 46, 46, $accent);
        ob_start();
        imagewebp($image, null, 90);

        return (string) ob_get_clean();
    }
}
