<?php

namespace App\Http\Requests\JobCategories;

use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use Illuminate\Validation\Rules\Enum;
use SanderMuller\FluentValidation\FluentRule;

final class ReviewProfessionSuggestionRequest extends PageRequest
{
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [
                ...parent::rules(),
                'status' => FluentRule::enum(ProfessionSuggestionStatus::class)->sometimes(),
            ];
        }

        return [
            'status' => FluentRule::enum(ProfessionSuggestionStatus::class,
                static fn (Enum $rule) => $rule->except([ProfessionSuggestionStatus::Pending]))->required(),
            'profession_id' => Fields::id()->nullable()->prohibitedIf('status', ProfessionSuggestionStatus::Rejected->value),
            'review_note' => Fields::text(1500)->requiredIf('status', ProfessionSuggestionStatus::Rejected->value)->nullable(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function status(): ProfessionSuggestionStatus
    {
        return ProfessionSuggestionStatus::from($this->validated('status', ProfessionSuggestionStatus::Pending->value));
    }
}
