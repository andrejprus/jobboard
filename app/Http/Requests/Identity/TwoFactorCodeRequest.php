<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;

final class TwoFactorCodeRequest extends TwoFactorSetupRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'two_factor_code' => Fields::text(40)->required()];
    }
}
