<?php

namespace App\Http\Requests\Account;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class RequestPasswordLink extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['email' => Fields::email()->required()->rule('string')];
    }
}
