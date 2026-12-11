<?php

namespace App\Actions\TalentPools;

use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Queries\TalentPools\TalentPoolQuery;
use Illuminate\Support\Facades\DB;

final readonly class CreateTalentList
{
    public function __construct(private TalentPoolQuery $query) {}

    public function handle(Company $company, string $name, ?string $category): ?RecruitmentTalentList
    {
        return DB::transaction(function () use ($company, $name, $category) {
            $inserted = RecruitmentTalentList::query()->insertOrIgnore([
                'name' => $name, 'category' => $category, 'company_id' => $company->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            ApiProblem::when(! $inserted, 409, 'recruitment_validation.talent.duplicate_list');

            return $this->query->companyLists($company)->where('name', $name)->first(['id', 'name', 'category']);
        }, attempts: 3);
    }
}
