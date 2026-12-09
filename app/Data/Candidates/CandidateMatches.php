<?php

namespace App\Data\Candidates;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class CandidateMatches
{
    /** @param LengthAwarePaginator<int, User> $candidates */
    public function __construct(
        public Company $company,
        public JobListing $job,
        public LengthAwarePaginator $candidates,
    ) {}
}
