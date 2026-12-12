<?php

namespace App\Http\Responses;

use App\Models\Media\RecruitmentDocument;
use App\Services\Media\Recruitment\DocumentContent;
use App\Services\Media\Recruitment\DocumentFiles;
use App\Services\Media\Recruitment\DocumentScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RecruitmentDocumentFile
{
    public static function download(RecruitmentDocument $document, DocumentScope $scope): StreamedResponse
    {
        abort_unless(DocumentFiles::valid($scope, $document), 404);
        $name = trim((string) preg_replace('/[^\p{L}\p{M}\p{N} _()-]+/u', '-', $document->name), ' -') ?: 'document';
        $response = PrivateFileResponse::download($document->path, $name.'.'.DocumentContent::EXTENSIONS[$document->mime],
            $document->mime, $document->size_bytes);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        return $response;
    }
}
