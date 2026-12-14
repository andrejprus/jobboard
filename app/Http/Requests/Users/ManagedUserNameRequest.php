<?php

namespace App\Http\Requests\Users;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class ManagedUserNameRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'first_name' => Fields::text(100)->required(),
            'last_name' => Fields::text(100)->required(),
            'email' => FluentRule::field()->prohibited(),
            'role' => FluentRule::field()->prohibited(),
            'is_admin' => FluentRule::field()->prohibited(),
            'admin_level' => FluentRule::field()->prohibited(),
            'email_verified_at' => FluentRule::field()->prohibited(),
            'password' => FluentRule::field()->prohibited(),
        ];
    }
}
