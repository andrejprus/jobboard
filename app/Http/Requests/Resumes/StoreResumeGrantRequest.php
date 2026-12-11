<?php

namespace App\Http\Requests\Resumes;

use App\Models\Companies\Company;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreResumeGrantRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'version_id' => Fields::id()->required(),
            'company_id' => Fields::id()->required()->bail()->exists(Company::class, 'id'),
        ];
    }
}
