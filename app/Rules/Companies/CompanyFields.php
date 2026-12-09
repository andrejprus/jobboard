<?php

namespace App\Rules\Companies;

use App\Rules\Fields;

use SanderMuller\FluentValidation\FluentRule;

final class CompanyFields
{
    public static function rules(bool $create): array
    {
        return [
            'name' => Fields::text(255)->required()->when(! $create, fn ($rule) => $rule->sometimes()),
            'description' => FluentRule::string()->nullable(),
            'website' => Fields::safeUrl(255)->nullable(),
            'logo' => Fields::safeUrl(255)->nullable(),
        ];
    }
}
