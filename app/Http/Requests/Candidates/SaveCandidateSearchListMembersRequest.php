<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class SaveCandidateSearchListMembersRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'candidate_ids' => FluentRule::list()->required()->min(1)->children(['*' => Fields::id()->required()->distinct()]),
        ];
    }
}
