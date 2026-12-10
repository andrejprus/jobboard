<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

class LoginRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'email' => Fields::email()->required()->rule('string'),
            'password' => Fields::text(1024)->required(),
            'two_factor_code' => Fields::text(40)->nullable(),
        ];
    }
}
