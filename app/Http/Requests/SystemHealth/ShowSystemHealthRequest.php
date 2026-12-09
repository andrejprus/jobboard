<?php

namespace App\Http\Requests\SystemHealth;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowSystemHealthRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'period' => FluentRule::string()->sometimes()->in(['today', 'week', 'month', 'year', 'all']),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
