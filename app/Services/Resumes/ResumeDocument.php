<?php

namespace App\Services\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\ContentManagement\RichTextDocument;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ResumeDocument
{
    public const NARRATIVE_LIMITS = [
        'summary' => 4000,
        'experience' => 10000,
        'education' => 6000,
        'skills' => 4000,
    ];

    public static function persist(ResumeDocumentData $input): array
    {
        if ($file = $input->file) {
            $format = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs('resumes', Str::uuid().'.'.$format, 'local');
            abort_unless($path, 500, 'The resume could not be stored.');

            return [
                'path' => $path,
                'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                'format' => $format,
                'size_bytes' => $file->getSize(),
            ];
        }

        $content = self::withPlainNarrative($input->content);
        $template = $input->template->value;
        $html = self::render($content, $template);
        $path = 'resumes/'.Str::uuid().'.html';
        abort_unless(Storage::disk('local')->put($path, $html), 500, 'The resume could not be stored.');

        return [
            'path' => $path,
            'original_name' => 'resume.html',
            'format' => 'html',
            'size_bytes' => strlen($html),
            'content' => $content,
            'template' => $template,
        ];
    }

    public static function toPdf(array $content, string $template): string
    {
        $renderer = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]));
        $renderer->setPaper('A4');
        $renderer->loadHtml(self::render($content, $template, true), 'UTF-8');
        $renderer->render();

        return $renderer->output();
    }

    public static function docxPreview(string $path): ?string
    {
        $paragraphs = ValidResumeFile::docxText($path);
        if ($paragraphs === null) {
            return null;
        }

        return '<!doctype html><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>Resume text preview</title><style>body{font:1rem/1.6 system-ui;max-width:48rem;margin:2rem auto;padding:1rem;overflow-wrap:anywhere;white-space:pre-wrap}</style>'
            .'<main>'.e(implode("\n", $paragraphs)).'</main>';
    }

    private static function withPlainNarrative(array $content): array
    {
        foreach (self::NARRATIVE_LIMITS as $field => $limit) {
            if (! isset($content['formatted'][$field])) {
                continue;
            }

            $document = RichTextDocument::document($content['formatted'][$field], 'content.formatted.'.$field, $limit);
            $content['formatted'][$field] = $document;
            $content[$field] = trim(RichTextDocument::plain($document));
        }

        return $content;
    }

    private static function renderSectionContent(array $content, string $field): string
    {
        $document = $content['formatted'][$field] ?? null;
        if (isset(self::NARRATIVE_LIMITS[$field]) && is_array($document)) {
            try {
                return RichTextDocument::html($document);
            } catch (ValidationException) {
                // Render the saved plain value if formatting from storage cannot be read.
            }
        }

        return '<p>'.e($content[$field]).'</p>';
    }

    private static function render(array $content, string $template, bool $pdf = false): string
    {
        $name = e($content['name']);
        $headline = e($content['headline'] ?? '');
        $sections = '';

        foreach ([
            'contacts' => 'Contact',
            'summary' => 'Profile',
            'experience' => 'Experience',
            'education' => 'Education',
            'skills' => 'Skills',
        ] as $key => $label) {
            if (filled($content[$key] ?? null)) {
                $sections .= "<section><h2>{$label}</h2>".self::renderSectionContent($content, $key).'</section>';
            }
        }

        $accent = $template === 'modern' ? '#164e63' : '#1f2937';
        $serif = $template === 'classic';
        $font = $pdf ? ($serif ? 'DejaVu Serif, serif' : 'DejaVu Sans, sans-serif') : ($serif ? 'Georgia, serif' : 'system-ui, sans-serif');
        $width = $template === 'compact' ? '620px' : '760px';
        $lineHeight = $template === 'compact' ? '1.35' : '1.5';

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$name} — Resume</title>
<style>
@page { margin: 18mm; }
body { margin: 3rem auto; padding: 0 1rem; max-width: {$width}; font: 16px/{$lineHeight} {$font}; color: #17212b; }
header { border-bottom: 2px solid {$accent}; padding-bottom: 0.6rem; }
h1, h2 { color: {$accent}; margin-bottom: 0; overflow-wrap: anywhere; }
h2 { font-size: 1.15rem; }
p { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0.4rem 0 1rem; }
h2 { break-after: avoid; }
@media print { body { margin: 0; padding: 0; max-width: none; font-size: 11pt; } }
</style>
</head>
<body><main><header><h1>{$name}</h1><p>{$headline}</p></header>{$sections}</main></body>
</html>
HTML;
    }
}
