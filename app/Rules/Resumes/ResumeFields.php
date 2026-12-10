<?php

namespace App\Rules\Resumes;

use App\Models\Resumes\Resume;
use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Closure;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\FluentRule;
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

    public static function catalogLanguage(?string $previous = null): StringRule
    {
        return self::language()->bail()->rule(static function (string $attribute, string $value, Closure $fail) use ($previous): void {
            if ($value === $previous) {
                return;
            }

            $code = strtolower(str_replace('_', '-', $value));
            $base = explode('-', $code, 2)[0];
            $known = DB::table('reference_entries')->where('kind', 'languages')->whereIn('code', array_unique([$code, $base]))
                ->pluck('active', 'code');
            // Existing API clients may still submit language tags that were never configured in the catalog.
            if (! ($known[$code] ?? $known[$base] ?? true)) {
                $fail('validation.exists')->translate();
            }
        });
    }

    public static function visibility(): FieldRule
    {
        return FluentRule::field()->in(Resume::ACCEPTED_VISIBILITIES);
    }
}
