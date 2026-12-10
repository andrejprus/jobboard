<?php

namespace App\Rules;

use App\Services\Localization\ManagedLanguage;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\EmailRule;
use SanderMuller\FluentValidation\Rules\FieldRule;
use SanderMuller\FluentValidation\Rules\NumericRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class Fields
{
    public const LOCALE_PATTERN = '/^'.ManagedLanguage::CODE.'$/D';

    public static function text(int $max): StringRule
    {
        return FluentRule::string()->max($max);
    }

    public static function email(int $max = 255): EmailRule
    {
        return FluentRule::email(defaults: false)->max($max);
    }

    public static function id(): NumericRule
    {
        return FluentRule::integer()->min(1);
    }

    public static function perPage(int $max = 50): NumericRule
    {
        return FluentRule::integer()->between(1, $max);
    }

    public static function page(): NumericRule
    {
        return FluentRule::integer()->between(1, 1_000_000);
    }

    public static function safeUrl(int $max = 2048): StringRule
    {
        return self::text($max)->rule(new SafeUrl);
    }

    public static function countryCode(): StringRule
    {
        return FluentRule::string()->alpha(ascii: true)->rule('size:2');
    }

    public static function amount(): FieldRule
    {
        return FluentRule::field()->rule('regex:/^(?:0|[1-9]\d{0,8})(?:\.\d{1,4})?$/D');
    }
}
