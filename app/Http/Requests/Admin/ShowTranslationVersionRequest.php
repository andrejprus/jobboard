<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowTranslationVersionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'version' => FluentRule::integer()->sometimes()->min(1),
        ];
    }
}
