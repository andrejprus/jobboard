<?php

namespace App\Rules\Resumes;

use App\Enums\Resumes\ResumeFormat;
use App\Rules\SafeUrl;
use Closure;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

final class ValidResumeFile implements ValidationRule
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    private const MAX_ENTRIES = 1000;

    private const MAX_EXPANDED_BYTES = 48 * 1024 * 1024;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid() || ! self::acceptableSize($value->path())) {
            $fail('career_validation.resume_unreadable')->translate();

            return;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($value->path());
        $extension = strtolower($value->getClientOriginalExtension());
        $valid = match (ResumeFormat::tryFrom($extension)) {
            ResumeFormat::Pdf => $mime === 'application/pdf' && self::validPdf((string) file_get_contents($value->path())),
            ResumeFormat::Docx => in_array($mime, ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], true)
                && self::document($value->path()) !== null,
            default => false,
        };
        if (! $valid) {
            $fail('career_validation.resume_invalid_format')->translate();
        }
    }

    public static function isValidPdfFile(string $path): bool
    {
        return self::acceptableSize($path) && (new \finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf'
            && self::validPdf((string) file_get_contents($path));
    }

    public static function docxText(string $path): ?array
    {
        $document = self::document($path);
        if ($document === null) {
            return null;
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $document->documentElement->namespaceURI);
        $paragraphs = [];
        foreach ($xpath->query('//w:p') as $paragraph) {
            $paragraphs[] = implode('', array_map(fn ($node) => match ($node->localName) {
                'tab' => "\t",
                'br', 'cr' => "\n",
                default => $node->textContent,
            }, iterator_to_array($xpath->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $paragraph))));
        }

        return $paragraphs;
    }

    private static function validPdf(string $data): bool
    {
        if (! preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)\R/', $data)
            || ! preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/', $data, $match)
            || ! preg_match('/\A(?:xref\b|\d+\s+\d+\s+obj\b)/', substr($data, (int) $match[1], 40))
            || ! preg_match('/\/Root\s+\d+\s+\d+\s+R\b/', $data)) {
            return false;
        }

        $names = static fn (string $contents): string => preg_replace_callback('/#([a-f0-9]{2})/i', fn (array $hex) => chr(hexdec($hex[1])), $contents);
        $active = static function (string $contents) use ($names): bool {
            // Text operands can contain terms such as PHP/JS without naming an action.
            $textOperands = <<<'PATTERN'
~(?<text>\((?:\\[^\r\n]|[^()\\\r\n]++|(?&text))*+\))(?=[\x09\x20]+Tj\b)~
PATTERN;
            $filtered = preg_replace($textOperands, '()', $contents) ?? $contents;

            return preg_match(
                '~/(?:JavaScript|JS|Launch|RichMedia|EmbeddedFile|EmbeddedFiles|Filespec|SubmitForm|ImportData|XFA|OpenAction|AA|Encrypt)(?=[\x00-\x20/<>\[\](){}/%]|$)~i',
                $names($filtered),
            ) !== 0;
        };
        if ($active($data)) {
            return false;
        }

        preg_match_all('~/(?:ObjStm)(?=[\x00-\x20/>])~', $names($data), $types, PREG_OFFSET_CAPTURE);
        if ($types[0] === []) {
            return true;
        }

        preg_match_all('~\bobj\s*(<<[^\r\n]*(?:\R(?!\s*(?:endobj|stream)\b)[^\r\n]*)*?)(?:\R\s*|\s+)stream(?:\r\n|\n|\r)~', $data, $streams, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $checked = 0;
        $expanded = 0;
        foreach ($streams as $stream) {
            $dictionary = $names($stream[1][0]);
            if (! preg_match('~/Type\s*/ObjStm\b~', $dictionary)) {
                continue;
            }
            if (! preg_match('~/Length\s+(\d+)(?![\d\s]+R\b)\b~', $dictionary, $length)) {
                return false;
            }
            $compressed = substr($data, $stream[0][1] + strlen($stream[0][0]), (int) $length[1]);
            $decoded = preg_match('~/Filter\s*/FlateDecode\b~', $dictionary)
                ? @zlib_decode($compressed, 4 * 1024 * 1024)
                : (str_contains($dictionary, '/Filter') ? false : $compressed);
            if (! is_string($decoded) || $active($decoded)) {
                return false;
            }
            $expanded += strlen($decoded);
            if (++$checked > 200 || $expanded > self::MAX_EXPANDED_BYTES) {
                return false;
            }
        }

        return $checked === count($types[0]);
    }

    private static function document(string $path): ?DOMDocument
    {
        if (! self::acceptableSize($path)) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return null;
            }
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                $name = $entry['name'] ?? '';
                if ($name === '' || strlen($name) > 255 || str_contains($name, '\\') || str_starts_with($name, '/')
                    || in_array('..', explode('/', $name), true)
                    || ($entry['encryption_method'] ?? 0) !== ZipArchive::EM_NONE
                    || preg_match('~(?:^|/)(?:vba[^/]*|embeddings|activeX|macros)(?:[./]|$)~i', $name)) {
                    return null;
                }
                $size += $entry['size'];
                if ($size > self::MAX_EXPANDED_BYTES) {
                    return null;
                }
                if (str_ends_with($name, '.rels') && ! self::safeRelations($zip->getFromIndex($index))) {
                    return null;
                }
            }

            $types = self::xml($zip->getFromName('[Content_Types].xml'));
            $document = self::xml($zip->getFromName('word/document.xml'));
            if ($types === null || $document === null || $document->documentElement->localName !== 'document'
                || ! in_array($document->documentElement->namespaceURI, [
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'http://purl.oclc.org/ooxml/wordprocessingml/main',
                ], true)) {
                return null;
            }
            foreach ($types->getElementsByTagNameNS('*', 'Override') as $type) {
                if ($type->getAttribute('PartName') === '/word/document.xml'
                    && $type->getAttribute('ContentType') === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml') {
                    return $document;
                }
            }

            return null;
        } finally {
            $zip->close();
        }
    }

    private static function safeRelations(string|false $source): bool
    {
        $relationships = self::xml($source);
        if ($relationships === null || $relationships->documentElement->localName !== 'Relationships') {
            return false;
        }
        foreach ($relationships->getElementsByTagNameNS('*', 'Relationship') as $relation) {
            $target = $relation->getAttribute('Target');
            $mailLink = str_starts_with(strtolower($target), 'mailto:')
                && filter_var(substr($target, 7), FILTER_VALIDATE_EMAIL);
            if (strcasecmp($relation->getAttribute('TargetMode'), 'External') === 0
                && (! str_ends_with($relation->getAttribute('Type'), '/hyperlink')
                    || (! $mailLink && ! SafeUrl::allows($target)))) {
                return false;
            }
        }

        return true;
    }

    private static function xml(string|false $source): ?DOMDocument
    {
        if (! is_string($source) || $source === '' || strlen($source) > 8 * 1024 * 1024) {
            return null;
        }
        $document = new DOMDocument;

        return @$document->loadXML($source, LIBXML_NONET) && $document->doctype === null ? $document : null;
    }

    private static function acceptableSize(string $path): bool
    {
        $size = is_file($path) ? filesize($path) : false;

        return is_int($size) && $size > 0 && $size <= self::MAX_FILE_BYTES;
    }
}
