<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use SanderMuller\FluentValidation\FluentRule;

final class RenameCandidateSearchRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'name' => FluentRule::string()->required()->max(150)];
    }
}
