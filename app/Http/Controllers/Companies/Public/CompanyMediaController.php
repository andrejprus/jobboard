<?php

namespace App\Http\Controllers\Companies\Public;

use App\Http\Requests\Media\ImageVariantRequest;
use App\Http\Responses\ImageVariant;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Companies\Company;
use App\Queries\Companies\CompanyCatalog;
use App\Services\Companies\CompanyMedia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyMediaController
{
    public function __invoke(ImageVariantRequest $request, Company $company, string $file, CompanyCatalog $catalog): StreamedResponse
    {
        $path = $catalog->publishedMedia($company, $file, $request->user('sanctum'));

        $width = $request->safe()->nullableInteger('w');

        $variant = $width === null ? null : ImageVariant::webp($path, $width);

        return $variant ?? PrivateFileResponse::inline($path, CompanyMedia::MIME_TYPES[pathinfo($file, PATHINFO_EXTENSION)]);
    }
}
