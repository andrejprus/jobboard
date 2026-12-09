<?php

namespace App\Http\Requests\Companies;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class CompanyJobsPageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['page' => Fields::id()->max(2147483647)->sometimes()->required()];
    }
}
