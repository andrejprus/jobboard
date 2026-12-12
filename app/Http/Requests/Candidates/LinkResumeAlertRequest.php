<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;

final class LinkResumeAlertRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'company_id' => Fields::id()->required()];
    }
}
