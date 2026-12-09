<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PrivateFileResponse
{
    public static function download(
        string $path,
        string $filename,
        string $mime = 'application/octet-stream',
        ?int $size = null,
        string $cacheControl = 'private, no-store',
    ): StreamedResponse {
        $headers = ['Content-Type' => $mime, 'Cache-Control' => $cacheControl, 'X-Content-Type-Options' => 'nosniff'];
        if ($size !== null) {
            $headers['Content-Length'] = $size;
        }

        return Storage::disk('local')->download($path, $filename, $headers);
    }
}
