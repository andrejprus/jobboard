<?php

namespace App\Http\Requests\Account;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class LoginRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['email' => Fields::email()->required()->rule('string'), 'password' => Fields::text(1024)->required()];
    }
}
