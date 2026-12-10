<?php

namespace App\Http\Requests\TranslationManagement;

use App\Data\TranslationManagement\TranslationTransitionData;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class TransitionTranslationRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->transition()->permission()->value);
    }

    public function rules(): array
    {
        $restore = $this->transition() === TranslationTransition::Restore;

        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'key' => Fields::text(160)->required(),
            'expected_revision' => FluentRule::integer()->required()->min(0),
            'restore_revision' => $restore ? Fields::id()->required() : FluentRule::field()->missing(),
            'comment' => Fields::text(TranslationQuality::MAX_COMMENT_LENGTH)->nullable(),
        ];
    }

    public function payload(): TranslationTransitionData
    {
        return new TranslationTransitionData($this->validated('locale'), $this->validated('key'), $this->transition(),
            $this->safe()->integer('expected_revision'), $this->safe()->nullableInteger('restore_revision'), $this->validated('comment'));
    }

    private function transition(): TranslationTransition
    {
        $value = $this->route('transition');

        return $value instanceof TranslationTransition ? $value : TranslationTransition::from($value);
    }
}
