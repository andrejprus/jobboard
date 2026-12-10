<?php

namespace App\Http\Requests\ContentManagement;

use App\Enums\TranslationManagement\TranslationTransition;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class TransitionPlatformContentRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'expected_revision' => FluentRule::integer()->min(1)->required(),
            'restore_revision' => $this->route('transition') === TranslationTransition::Restore
                ? FluentRule::integer()->min(1)->required() : FluentRule::field()->missing(),
        ];
    }
}
