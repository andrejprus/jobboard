<?php

namespace App\Http\Requests\Candidate;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SearchCompaniesRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'search' => FluentRule::string()->nullable()->max(150),
            'ids' => FluentRule::array()->nullable()->max(200)->each(FluentRule::integer()->distinct()),
        ];
    }
}
