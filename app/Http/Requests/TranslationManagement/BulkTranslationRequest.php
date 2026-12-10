<?php

namespace App\Http\Requests\TranslationManagement;

use App\Data\TranslationManagement\BulkTranslationData;
use App\Data\TranslationManagement\TranslationTransitionData;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationQuality;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class BulkTranslationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'transition' => FluentRule::enum(TranslationTransition::class, fn (Enum $rule) => $rule->except([TranslationTransition::Restore]))->required(),
            'items' => FluentRule::list()->required()->between(1, 100)->each(FluentRule::array(['key', 'expected_revision'])->required()->children([
                'key' => Fields::text(160)->required()->distinct(),
                'expected_revision' => FluentRule::integer()->required()->min(0),
            ])),
            'comment' => Fields::text(TranslationQuality::MAX_COMMENT_LENGTH)->nullable(),
        ];
    }

    public function payload(): BulkTranslationData
    {
        $safe = $this->validated();
        $locale = $safe['locale'];
        $transition = TranslationTransition::from($safe['transition']);
        $comment = $safe['comment'] ?? null;
        $items = array_map(static fn (array $item): TranslationTransitionData => new TranslationTransitionData(
            $locale, $item['key'], $transition, (int) $item['expected_revision'], null, $comment,
        ), $safe['items']);

        return new BulkTranslationData($locale, $transition, $items);
    }
}
