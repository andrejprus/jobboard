<?php

namespace App\Rules\Companies;

use App\Rules\Fields;
use Closure;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepository;
use SanderMuller\FluentValidation\Rules\StringRule;

final class CompanyJurisdiction
{
    public static function rules(?string $country): array
    {
        return [
            'registration_number' => Fields::text(100)->nullable()->rule(new ValidCompanyRegistrationNumber($country)),
            'vat_number' => Fields::text(100)->nullable()->rule(new ValidVatNumber($country)),
            'postal_code' => self::postalCode($country),
        ];
    }

    private static function postalCode(?string $country): StringRule
    {
        return Fields::text(20)->nullable()->rule(function (string $attribute, mixed $value, Closure $fail) use ($country): void {
            if ($country === null) {
                $fail('jobboard_validation.postal_country')->translate();
            } elseif (is_string($value)) {
                $pattern = (new AddressFormatRepository)->get($country)->getPostalCodePattern();
                if ($pattern !== null && preg_match('~\A(?:'.str_replace('~', '\\~', $pattern).')\z~iu', trim($value)) !== 1) {
                    $fail('jobboard_validation.postal_format')->translate();
                }
            }
        });
    }
}
