<?php

namespace App\Http\Requests\Identity;

use App\Services\Identity\Passwords;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResetPasswordRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'email' => Fields::email()->required()->rule('string'),
            'token' => Fields::text(128)->required(),
            'password' => Passwords::rules(),
        ];
    }
}
