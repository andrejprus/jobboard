<?php

namespace App\Http\Controllers\Companies\Public;

use App\Http\Responses\CompanyDocumentFile;
use App\Models\Users\User;
use App\Queries\Companies\CompanyCatalog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyDocumentsController
{
    public function download(Request $request, CompanyCatalog $companies, string $company, int $document): StreamedResponse
    {
        $viewer = $request->user('sanctum');
        $owner = $companies->publishedCompanies($viewer instanceof User ? $viewer : null)
            ->with('publicProfile')->where('slug', $company)->firstOrFail();
        abort_if($owner->publicProfile?->discloses('business_information') === false, 404);

        return CompanyDocumentFile::download($owner->documents()->published()->findOrFail($document));
    }
}
