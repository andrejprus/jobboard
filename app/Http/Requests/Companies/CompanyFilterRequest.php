<?php

namespace App\Http\Requests\Companies;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class CompanyFilterRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            ...self::companyRules(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public static function companyRules(): array
    {
        return ['company_id' => Fields::id()->sometimes()->required()];
    }

    public function companyId(): ?int
    {
        return $this->safe()->nullableInteger('company_id');
    }
}
