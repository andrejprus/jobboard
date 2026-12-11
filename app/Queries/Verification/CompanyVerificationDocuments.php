<?php

namespace App\Queries\Verification;

use App\Models\Companies\Company;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Database\Eloquent\Collection;

final class CompanyVerificationDocuments
{
    private const METADATA = ['id', 'name', 'mime_type', 'size_bytes', 'created_at'];

    /** @return Collection<int, CompanyVerificationDocument> */
    public function latest(Company $company): Collection
    {
        return $company->verificationDocuments()->latest('id')->limit(50)->get(self::METADATA);
    }

    public function hasSubmitted(Company $company): bool
    {
        return $company->verificationDocuments()->exists();
    }

    public function file(Company $company, int $id): ?CompanyVerificationDocument
    {
        return $company->verificationDocuments()->find($id, ['id', 'path', 'name', 'mime_type']);
    }
}
