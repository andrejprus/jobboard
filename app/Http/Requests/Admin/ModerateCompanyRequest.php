<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateCompanyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()->required()->in(['verify', 'reject', 'request_documents', 'restrict', 'restore']),
            'note' => FluentRule::string()->requiredIf('action', 'reject', 'request_documents', 'restrict')->nullable()->max(1000),
        ];
    }
}
