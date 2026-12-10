<?php

namespace App\Actions\Resumes;

use App\Models\Resumes\ResumeVersion;
use App\Services\Resumes\ResumeDocument;

final class ExportResumePdf
{
    public function __invoke(ResumeVersion $version): string
    {
        abort_unless(is_array($version->content) && $version->template !== null, 404);

        return ResumeDocument::toPdf($version->content, $version->template, $version->language);
    }
}
