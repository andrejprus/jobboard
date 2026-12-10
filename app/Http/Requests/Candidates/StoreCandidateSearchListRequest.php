<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;

final class StoreCandidateSearchListRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'name' => Fields::text(150)->required()];
    }
}
