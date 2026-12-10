<?php

namespace App\Http\Controllers\Companies\Public;

use App\Http\Responses\PrivateFileResponse;
use App\Models\Companies\Company;
use App\Queries\Companies\CompanyCatalog;
use App\Services\Companies\CompanyMedia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyMediaController
{
    public function __invoke(Company $company, string $file, CompanyCatalog $catalog): StreamedResponse
    {
        $path = $catalog->publishedMedia($company, $file);
        return PrivateFileResponse::inline($path, CompanyMedia::MIME_TYPES[pathinfo($file, PATHINFO_EXTENSION)]);
    }
}
