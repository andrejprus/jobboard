<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Rules\Fields;

final class DestroyManagedUserRequest extends SensitiveAccessRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'privacy_request_id' => Fields::id()->required(),
        ];
    }
}
