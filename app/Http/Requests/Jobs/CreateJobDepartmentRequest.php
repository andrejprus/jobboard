<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;

final class CreateJobDepartmentRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => Fields::text(120)->required()->min(2),
        ];
    }
}
