<?php

namespace App\Queries\Resumes;

use App\Models\Companies\Company;
use App\Models\Resumes\ResumeGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class EmployerResumeGrants
{
    public function forCandidate(Company $company, int $candidate): Collection
    {
        return ResumeGrant::query()->availableTo($company)
            ->whereHas('version.resume', fn (Builder $resume) => $resume->where('user_id', $candidate))
            ->with('version.resume')->latest('id')->get();
    }

    public function find(Company $company, int $grant): ResumeGrant
    {
        return ResumeGrant::query()->availableTo($company)->with('version.resume.owner')->findOrFail($grant);
    }
}
