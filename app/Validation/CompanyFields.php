<?php

namespace App\Validation;

use SanderMuller\FluentValidation\FluentRule;

final class CompanyFields
{
    public static function rules(bool $create): array
    {
        return [
            'name' => Fields::text(255)->required()->when(! $create, fn ($rule) => $rule->sometimes()),
            'description' => FluentRule::string()->nullable(),
            'website' => Fields::text(255)->nullable()->url(),
            'logo' => Fields::text(255)->nullable()->url(),
        ];
    }
}
