<?php

namespace App\Http\Requests\CandidateProfiles;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ReorderWorkExperienceRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'ids' => FluentRule::list()->required()->min(2)->max(100)
                ->each(FluentRule::integer()->required()->min(1)->distinct()),
        ];
    }
}
