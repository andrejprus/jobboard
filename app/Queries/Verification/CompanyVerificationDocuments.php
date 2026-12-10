<?php

namespace App\Queries\Verification;

use App\Models\Companies\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CompanyVerificationDocuments
{
    private const METADATA = ['id', 'name', 'mime_type', 'size_bytes', 'created_at'];

    public function latest(Company $company): Collection
    {
        return $this->query($company)->latest('id')->limit(50)->get(self::METADATA);
    }

    public function hasSubmitted(Company $company): bool
    {
        return $this->query($company)->exists();
    }

    public function metadata(Company $company, int $id): object
    {
        return $this->query($company)->where('id', $id)->first(self::METADATA);
    }

    public function file(Company $company, int $id): ?object
    {
        return $this->query($company)->where('id', $id)->first(['id', 'path', 'name', 'mime_type']);
    }

    private function query(Company $company): Builder
    {
        return DB::table('company_verification_documents')->where('company_id', $company->id);
    }
}
