<?php

namespace App\Http\Resources\Resumes\Candidate;

use App\Enums\Resumes\ResumeFormat;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Resumes\ResumeVersion;
use App\Services\Applications\ApplicationDocuments;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResumeFileResponse
{
    public function download(ResumeVersion $document, bool $preview): Response|StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless(ApplicationDocuments::isResumePath($document->path) && $disk->exists($document->path), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($preview) {
            $previewHeaders = $headers + [
                'Content-Type' => $document->format === ResumeFormat::Pdf ? 'application/pdf' : 'text/html; charset=UTF-8',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ];
            if ($document->format === ResumeFormat::Docx) {
                $html = ResumeDocument::docxPreview($disk->path($document->path), $document->language);
                abort_if($html === null, 422, __('career_validation.resume_preview_unavailable'));

                return response($html, 200, $previewHeaders);
            }

            return $disk->response($document->path, $document->safeFilename(), $previewHeaders);
        }

        return PrivateFileResponse::download($document->path, $document->safeFilename());
    }

    public function exportPdf(string $pdf, bool $inline = false): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="resume.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
