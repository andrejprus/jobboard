<?php

namespace App\Http\Requests\SystemHealth;

use App\Enums\Analytics\DashboardPeriod;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ShowSystemHealthRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'period' => FluentRule::enum(DashboardPeriod::class)->sometimes(),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
