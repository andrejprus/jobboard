<?php

namespace App\Http\Requests\Seo;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SeoVersionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'version' => Fields::id()->required(),
            'approved' => $this->route('operation') === 'publish'
                ? FluentRule::field()->required()->rule('accepted')
                : FluentRule::field()->missing(),
        ];
    }
}
