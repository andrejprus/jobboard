<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResolvePrivacyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'status' => FluentRule::field()->required()->in(['approved', 'rejected']),
            'note' => FluentRule::string()->required()->max(1000),
        ];
    }
}
