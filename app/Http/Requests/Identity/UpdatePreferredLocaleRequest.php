<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;
use App\Rules\Identity\SupportedLocale;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdatePreferredLocaleRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'preferred_locale' => Fields::text(SupportedLocale::MAX_LENGTH)
                ->bail()
                ->required()
                ->rule(SupportedLocale::rule()),
        ];
    }
}
