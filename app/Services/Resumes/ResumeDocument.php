<?php

namespace App\Services\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Enums\Resumes\ResumeFormat;
use App\Enums\Resumes\ResumeTemplate;
use App\Queries\Resumes\ResumeOccupationLabels;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\ContentManagement\RichTextDocument;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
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

        return view('components.documents.docx-preview', [
            'locale' => $locale,
            'title' => __('resumes.document.preview_title', [], self::labelLocale($locale)),
            'paragraphs' => $paragraphs,
        ])->render();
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

    private static function formattedSection(array $content, string $field): ?HtmlString
    {
        $document = $content['formatted'][$field] ?? null;
        if (isset(self::NARRATIVE_LIMITS[$field]) && is_array($document)) {
            try {
                return new HtmlString(RichTextDocument::html($document));
            } catch (ValidationException) {
                // Render the saved plain value if formatting from storage cannot be read.
            }
        }

        return null;
    }

    private static function labelLocale(string $locale): string
    {
        $tag = strtolower(str_replace('_', '-', $locale));

        return explode('-', $tag, 2)[0];
    }

    private static function render(array $content, ResumeTemplate $template, ?string $documentLanguage, bool $pdf = false): string
    {
        $locale = $documentLanguage ?? app()->getLocale();
        $labelLocale = self::labelLocale($locale);
        $sections = [];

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
                $sections[] = [
                    'label' => __($translationKey, [], $labelLocale),
                    'text' => $content[$key],
                    'formatted' => self::formattedSection($content, $key),
                ];
            }
        }

        return view('components.documents.resume', [
            'locale' => $locale,
            'title' => __('resumes.document.title', ['name' => $content['name']], $labelLocale),
            'name' => $content['name'],
            'headline' => $content['headline'] ?? '',
            'occupations' => ResumeOccupationLabels::documentLines($content, $labelLocale),
            'sections' => $sections,
            'template' => $template,
            'pdf' => $pdf,
        ])->render();
    }
}
