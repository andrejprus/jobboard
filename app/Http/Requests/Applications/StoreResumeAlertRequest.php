<?php

namespace App\Http\Requests\Applications;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreResumeAlertRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(255)->required(),
            'keywords' => Fields::text(255)->nullable(),
            'search_criteria' => FluentRule::array()->nullable()->max(50),
        ];
    }
}
