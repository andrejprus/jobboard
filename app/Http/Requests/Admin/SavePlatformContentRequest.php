<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SavePlatformContentRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required()->max(150),
            'body' => FluentRule::string()->required()->max(20000),
            'published' => FluentRule::boolean()->required(),
        ];
    }
}
