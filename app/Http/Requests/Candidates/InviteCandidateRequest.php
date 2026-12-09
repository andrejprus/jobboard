<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;

final class InviteCandidateRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'job_id' => Fields::id()->required(),
        ];
    }
}
