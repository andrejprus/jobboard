<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;

final class IssueClientTokenRequest extends LoginRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'device_name' => Fields::text(100)->required()];
    }
}
