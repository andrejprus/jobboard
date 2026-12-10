<?php

namespace App\Actions\Resumes;

use App\Enums\Resumes\ResumeTemplate;
use App\Services\Resumes\ResumeDocument;

final class PreviewResumePdf
{
    public function __invoke(array $content, ResumeTemplate $template, string $language): string
    {
        return ResumeDocument::previewPdf($content, $template, $language);
    }
}
