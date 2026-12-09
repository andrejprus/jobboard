<?php

namespace App\Http\Requests\Jobs;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class JobContextRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->nullable(),
        ];
    }
}
