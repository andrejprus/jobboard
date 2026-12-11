<?php

namespace App\Actions\TalentPools;

use App\Models\Companies\Company;
use App\Queries\TalentPools\TalentPoolQuery;
use Illuminate\Support\Facades\DB;

final readonly class RemoveCandidateFromTalentPool
{
    public function __construct(private TalentPoolQuery $query) {}

    public function handle(Company $company, int $list, int $application): void
    {
        DB::transaction(function () use ($company, $list, $application) {
            $record = $this->query->companyLists($company)->whereKey($list)->lockForUpdate()->firstOrFail(['id']);
            $record->entries()->where('application_id', $application)->delete();
        }, attempts: 3);
    }
}
