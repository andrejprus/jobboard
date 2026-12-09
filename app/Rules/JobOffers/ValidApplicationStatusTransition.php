<?php

namespace App\Rules\JobOffers;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidApplicationStatusTransition implements ValidationRule
{
    public const string STAGE_KEY = '/^[a-z][a-z0-9-]*$/D';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::STAGE_KEY, $value) !== 1) {
            $fail('recruitment_validation.pipeline.unknown_stage')->translate();
        }
    }

    public static function allows(string $publicStatus, ?string $latestOfferStatus): bool
    {
        return match ($latestOfferStatus) {
            null => true,
            'sent' => $publicStatus === 'offer',
            'accepted' => $publicStatus !== 'offer',
            default => ! in_array($publicStatus, ['offer', 'offer_accepted', 'hired'], true),
        };
    }
}
