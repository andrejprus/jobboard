<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SensitiveAccessRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'justification' => FluentRule::string()->required()->min(10)->max(500),
        ];
    }
}
