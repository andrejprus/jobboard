<?php

namespace App\Rules\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Fields;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Localization\ManagedLanguage;
use App\Services\Resumes\ResumeDocument;
use Closure;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;
use SanderMuller\FluentValidation\Rules\FieldRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class ResumeFields
{
    public const LOCALE_PATTERN = '/^(?:'.ManagedLanguage::CODE.'|[a-zA-Z]{2,3}(?:[_-][a-zA-Z]{2,4})?)$/D';

    public static function title(): StringRule
    {
        return Fields::text(150);
    }

    public static function language(): StringRule
    {
        return Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->regex(self::LOCALE_PATTERN);
    }

    public static function catalogLanguage(?string $previous = null, bool $requireKnown = false): StringRule
    {
        return self::language()->bail()->rule(static function (string $attribute, string $value, Closure $fail) use ($previous, $requireKnown): void {
            if ($value === $previous) {
                return;
            }

            $code = strtolower(str_replace('_', '-', $value));
            $base = explode('-', $code, 2)[0];
            $known = ReferenceEntry::query()->where('kind', 'languages')->whereIn('code', array_unique([$code, $base]))
                ->pluck('active', 'code');
            // Existing clients can submit regional variants outside the enabled catalog.
            $allowUnlisted = ! $requireKnown || $code !== $base;
            if (! ($known[$code] ?? $known[$base] ?? $allowUnlisted)) {
                $fail('validation.exists')->translate();
            }
        });
    }

    public static function visibility(): FieldRule
    {
        return FluentRule::enum(ResumeVisibility::class);
    }

    public static function content(): ArrayRule
    {
        $formatted = [];
        $content = [
            'name' => Fields::text(150)->requiredWith('content'),
            'headline' => Fields::text(150)->nullable(),
            'contacts' => Fields::text(2000)->nullable(),
        ];
        foreach (ResumeDocument::NARRATIVE_LIMITS as $field => $limit) {
            $content[$field] = Fields::text($limit)->nullable();
            $formatted[$field] = FluentRule::array()->bail()->sometimes()->rule(
                static function (string $attribute, mixed $value, Closure $fail) use ($limit): void {
                    try {
                        RichTextDocument::document($value, $attribute, $limit);
                    } catch (ValidationException $exception) {
                        $fail($exception->errors()[$attribute][0] ?? $exception->getMessage());
                    }
                },
            );
        }
        $content['formatted'] = FluentRule::array(array_keys($formatted))->sometimes()->children($formatted);

        return FluentRule::array(array_keys($content))->children($content);
    }
}
