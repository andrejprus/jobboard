<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Services\ContentManagement\AndroidRelease;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AndroidDownloadController
{
    public function __invoke(AndroidRelease $release): BinaryFileResponse
    {
        $details = $release->details();
        abort_if($details === null, 404);

        return response()->download($release->path(), $details['filename'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-cache, must-revalidate',
        ])->setEtag($details['sha256']);
    }
}
