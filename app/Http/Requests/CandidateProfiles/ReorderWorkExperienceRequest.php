<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Rules\Fields;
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
            'ids' => FluentRule::list()->required()->min(2),
            'ids.*' => Fields::id()->required()->distinct(),
        ];
    }
}
