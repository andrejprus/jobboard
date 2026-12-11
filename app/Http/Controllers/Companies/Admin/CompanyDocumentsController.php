<?php

namespace App\Http\Controllers\Companies\Admin;

use App\Enums\Companies\CompanyDocumentVisibility;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Responses\CompanyDocumentFile;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Services\Audit\AuditLogger;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CompanyDocumentsController
{
    public function download(SensitiveAccessRequest $request, Company $company, CompanyDocument $document, AuditLogger $audit): StreamedResponse
    {
        abort_unless($document->visibility === CompanyDocumentVisibility::Administrators, 404);
        $audit->recordSensitive('company.document_downloaded', $company, $request->validated('justification'), ['document_id' => $document->id]);

        return CompanyDocumentFile::download($document);
    }
}
