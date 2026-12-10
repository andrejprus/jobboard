<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Media\ImageVariantRequest;

final class EmployerAvatarRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'w' => ImageVariantRequest::widthRule()];
    }
}
