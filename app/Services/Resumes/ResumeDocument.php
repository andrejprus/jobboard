<?php

namespace App\Services\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Enums\Resumes\ResumeFormat;
use App\Enums\Resumes\ResumeTemplate;
use App\Queries\Resumes\ResumeOccupationLabels;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Localization\ManagedLanguage;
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
        'languages' => 4000,
        'certifications' => 6000,
    ];

    public static function persist(ResumeDocumentData $input, ?string $language = null): array
    {
        if ($file = $input->file) {
            $format = ResumeFormat::from(strtolower($file->getClientOriginalExtension()));
            $path = $file->storeAs('resumes', Str::uuid().'.'.$format->value, 'local');
            abort_unless($path, 500, __('resumes.errors.store'));

            return [
                'path' => $path,
                'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                'format' => $format,
                'size_bytes' => $file->getSize(),
                'content' => $input->content ?: null,
            ];
        }

        $content = self::withPlainNarrative($input->content);
        $template = $input->template;
        $html = self::render($content, $template, $language);
        $path = 'resumes/'.Str::uuid().'.html';
        abort_unless(Storage::disk('local')->put($path, $html), 500, __('resumes.errors.store'));

        return [
            'path' => $path,
            'original_name' => 'resume.html',
            'format' => ResumeFormat::Html,
            'size_bytes' => strlen($html),
            'content' => $content,
            'template' => $template,
        ];
    }

    public static function toPdf(array $content, ResumeTemplate $template, ?string $language = null): string
    {
        $renderer = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]));
        $renderer->setPaper('A4');
        $renderer->loadHtml(self::render($content, $template, $language, pdf: true), 'UTF-8');
        $renderer->render();

        return $renderer->output();
    }

    public static function previewPdf(array $content, ResumeTemplate $template, string $language): string
    {
        return self::toPdf(self::withPlainNarrative($content), $template, $language);
    }

    public static function docxPreview(string $path, ?string $documentLanguage = null): ?string
    {
        $paragraphs = ValidResumeFile::docxText($path);
        if ($paragraphs === null) {
            return null;
        }

        $locale = $documentLanguage ?? app()->getLocale();
        $language = e(str_replace('_', '-', $locale));
        $direction = ManagedLanguage::direction($locale);

        return '<!doctype html><html lang="'.$language.'" dir="'.$direction.'"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.e(__('resumes.document.preview_title', [], self::labelLocale($locale))).'</title><style>body{font:1rem/1.6 system-ui;max-width:48rem;margin:2rem auto;padding:1rem;overflow-wrap:anywhere}p{white-space:pre-wrap}</style>'
            .'<main>'.implode('', array_map(fn (string $text) => '<p>'.e($text).'</p>', $paragraphs)).'</main></html>';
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

    private static function labelLocale(string $locale): string
    {
        $tag = strtolower(str_replace('_', '-', $locale));

        return explode('-', $tag, 2)[0];
    }

    private static function render(array $content, ResumeTemplate $template, ?string $documentLanguage, bool $pdf = false): string
    {
        $locale = $documentLanguage ?? app()->getLocale();
        $language = e(str_replace('_', '-', $locale));
        $direction = ManagedLanguage::direction($locale);
        $labelLocale = self::labelLocale($locale);
        $title = e(__('resumes.document.title', ['name' => $content['name']], $labelLocale));
        $name = e($content['name']);
        $headline = e($content['headline'] ?? '');
        $occupation = '';
        foreach (ResumeOccupationLabels::documentLines($content, $labelLocale) as $line) {
            $occupation .= '<p>'.e($line).'</p>';
        }
        $sections = '';

        foreach ([
            'contacts' => 'resumes.sections.contacts',
            'summary' => 'resumes.sections.summary',
            'experience' => 'resumes.sections.experience',
            'education' => 'resumes.sections.education',
            'skills' => 'resumes.sections.skills',
            'languages' => 'resumes.sections.languages',
            'certifications' => 'resumes.sections.certifications',
        ] as $key => $translationKey) {
            if (filled($content[$key] ?? null)) {
                $label = e(__($translationKey, [], $labelLocale));
                $sections .= "<section><h2>{$label}</h2>".self::renderSectionContent($content, $key).'</section>';
            }
        }

        $accent = $template === ResumeTemplate::Modern ? '#164e63' : '#1f2937';
        $serif = $template === ResumeTemplate::Classic;
        $font = $pdf ? ($serif ? 'DejaVu Serif, serif' : 'DejaVu Sans, sans-serif') : ($serif ? 'Georgia, serif' : 'system-ui, sans-serif');
        $width = $template === ResumeTemplate::Compact ? '620px' : '760px';
        $lineHeight = $template === ResumeTemplate::Compact ? '1.35' : '1.5';

        return <<<HTML
<!doctype html>
<html lang="{$language}" dir="{$direction}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title}</title>
<style>
@page { margin: 18mm; }
body { margin: 3rem auto; padding: 0 1rem; max-width: {$width}; font-family: {$font}; font-size: 16px; line-height: {$lineHeight}; color: #17212b; direction: {$direction}; }
header { border-bottom: 2px solid {$accent}; padding-bottom: 0.6rem; }
h1, h2 { color: {$accent}; margin-bottom: 0; overflow-wrap: anywhere; }
h2 { font-size: 1.15rem; }
p { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0.4rem 0 1rem; }
h2 { break-after: avoid; }
@media print { body { margin: 0; padding: 0; max-width: none; font-size: 11pt; } }
</style>
</head>
<body><main><header><h1>{$name}</h1><p>{$headline}</p>{$occupation}</header>{$sections}</main></body>
</html>
HTML;
    }
}
