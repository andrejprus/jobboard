<?php

namespace App\Http\Responses;

use App\Models\Companies\CompanyDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyDocumentFile
{
    public static function download(CompanyDocument $file): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return PrivateFileResponse::download($file->path, $file->filename, $file->mime, $file->size_bytes);
    }
}
