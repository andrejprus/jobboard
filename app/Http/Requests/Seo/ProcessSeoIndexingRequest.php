<?php

namespace App\Http\Requests\Seo;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ProcessSeoIndexingRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['limit' => FluentRule::integer()->sometimes()->between(1, 5)];
    }
}
