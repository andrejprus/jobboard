<?php

namespace App\Http\Requests\Localization;

use App\Models\Localization\ManagedLocale;
use App\Rules\Fields;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveTerminologyRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $plainText = static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match('/<\s*[!?\/a-z]|[\x00-\x08\x0B\x0C\x0E-\x1F]/iu', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== 0) {
                $fail('translations.errors.unsafe_content')->translate();
            }
        };

        return [
            'source_locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN)->exists(ManagedLocale::class, 'code'),
            'target_locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN)->different('source_locale')->exists(ManagedLocale::class, 'code'),
            'source_term' => [FluentRule::string()->required()->max(200), $plainText],
            'preferred_translation' => [FluentRule::string()->required()->max(200), $plainText],
            'context' => [FluentRule::string()->nullable()->max(160), $plainText],
            'notes' => [FluentRule::string()->nullable()->max(1000), $plainText],
            'alternatives' => FluentRule::list()->max(20),
            'alternatives.*' => [FluentRule::string()->required()->distinct()->max(200), $plainText],
            'forbidden' => FluentRule::list()->max(20),
            'forbidden.*' => [FluentRule::string()->required()->distinct()->max(200), $plainText],
            'is_required' => FluentRule::boolean(),
        ];
    }
}
