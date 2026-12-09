<?php

namespace App\Http\Requests\Companies;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SearchCompaniesRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'search' => Fields::text(150)->nullable(),
            'ids' => FluentRule::list()->nullable()->max(200)->each(Fields::id()->required()->distinct()),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
