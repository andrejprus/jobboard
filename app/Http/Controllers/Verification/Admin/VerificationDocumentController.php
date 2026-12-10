<?php

namespace App\Http\Controllers\Verification\Admin;

use App\Actions\Verification\AccessCompanyVerificationDocument;
use App\Actions\Verification\StoreCompanyVerificationDocument;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Verification\StoreVerificationDocumentRequest;
use App\Http\Resources\Verification\CompanyVerificationDocumentResource;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Companies\Company;
use App\Queries\Verification\CompanyVerificationDocuments;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VerificationDocumentController
{
    public function companyIndex(Request $request, Company $company, CompanyVerificationDocuments $documents): AnonymousResourceCollection
    {
        abort_unless(CompanyAccess::allows($request->user(), $company, CompanyAccess::COMPANY_MANAGE), 403);

        return CompanyVerificationDocumentResource::collection($documents->latest($company));
    }

    public function companyStore(StoreVerificationDocumentRequest $request, Company $company, StoreCompanyVerificationDocument $store): JsonResponse
    {
        $file = $request->validated('document');
        $document = $store->run($request->user(), $company, $file->path(), $file->getClientOriginalName(), $file->getMimeType(), $file->getSize());

        return (new CompanyVerificationDocumentResource($document))->response()->setStatusCode(201);
    }

    public function download(SensitiveAccessRequest $request, Company $company, int $document, AccessCompanyVerificationDocument $access): StreamedResponse
    {
        $file = $access->run($company, $document, $request->validated('justification'));

        return PrivateFileResponse::download($file->path, $file->name, $file->mime_type, cacheControl: 'no-store');
    }
}
