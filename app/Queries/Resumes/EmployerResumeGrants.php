<?php

namespace App\Queries\Resumes;

use App\Models\Companies\Company;
use App\Models\Resumes\ResumeGrant;
use Illuminate\Pagination\Paginator;

final class EmployerResumeGrants
{
    public function forCandidate(Company $company, int $candidate, int $page): Paginator
    {
        return ResumeGrant::query()->availableTo($company, $candidate)
            ->with(['version:id,resume_id,version,format,created_at', 'version.resume:id,title,language'])
            ->latest('id')->simplePaginate(50, ['id', 'resume_version_id', 'company_id'], page: $page);
    }

    public function find(Company $company, int $grant): ResumeGrant
    {
        return ResumeGrant::query()->availableTo($company)->with('version.resume.owner')->findOrFail($grant);
    }
}
