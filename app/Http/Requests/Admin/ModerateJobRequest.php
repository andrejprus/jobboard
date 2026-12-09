<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateJobRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()->required()->in(['approve', 'reject', 'request_corrections', 'hide', 'archive']),
            'note' => FluentRule::string()->requiredIf('action', 'reject', 'request_corrections', 'hide', 'archive')->nullable()->max(1000),
        ];
    }
}
