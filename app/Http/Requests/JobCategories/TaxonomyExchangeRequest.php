<?php

namespace App\Http\Requests\JobCategories;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Queries\JobCategories\TaxonomyQuality;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class TaxonomyExchangeRequest extends AdminPageRequest
{
    public function messages(): array
    {
        $invalid = __('translations.errors.import_invalid');

        return [
            'checksum.required' => $invalid,
            'checksum.regex' => $invalid,
            'editorial_checksum.regex' => $invalid,
        ];
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return ['kind' => Fields::text(64)->nullable()->in(TaxonomyQuality::KINDS)];
        }

        return [
            'checksum' => FluentRule::regex('/^[0-9a-f]{64}$/D')->required(),
            'editorial_checksum' => FluentRule::regex('/^[0-9a-f]{64}$/D')->sometimes(),
            'source' => FluentRule::field()->missing(),
            'path' => FluentRule::field()->missing(),
            'url' => FluentRule::field()->missing(),
            'file' => FluentRule::field()->missing(),
        ];
    }
}
