<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\Rules\NumericRule;

final class ImageVariantRequest extends FormRequest
{
    use HasFluentRules;

    public const WIDTHS = [24, 32, 40, 48, 64, 80, 96, 128, 160, 192, 256, 320, 480, 768, 1024, 1440];

    public function rules(): array
    {
        return ['w' => self::widthRule()];
    }

    public static function widthRule(): NumericRule
    {
        return FluentRule::integer()->sometimes()->in(self::WIDTHS);
    }
}
