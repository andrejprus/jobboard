<?php

namespace App\Enums\Jobs;

use App\Enums\HasValues;

enum ScreeningQuestionType: string
{
    use HasValues;

    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Boolean = 'boolean';
    case Single = 'single';
    case Multiple = 'multiple';

    public function hasChoices(): bool
    {
        return $this === self::Single || $this === self::Multiple;
    }
}
