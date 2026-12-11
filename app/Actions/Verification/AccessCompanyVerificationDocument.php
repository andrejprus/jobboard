<?php

namespace App\Actions\Verification;

use App\Models\Companies\Company;
use App\Models\Verification\CompanyVerificationDocument;
use App\Queries\Verification\CompanyVerificationDocuments;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Storage;

final readonly class AccessCompanyVerificationDocument
{
    public function __construct(private CompanyVerificationDocuments $documents, private AuditLogger $audit) {}

    public function run(Company $company, int $id, string $justification): CompanyVerificationDocument
    {
        $document = $this->documents->file($company, $id);
        abort_unless($document && Storage::disk('local')->exists($document->path), 404);

        $this->audit->recordSensitive('company.verification_document_downloaded', $company, $justification, [
            'document_id' => $document->id,
        ]);

        return $document;
    }
}
