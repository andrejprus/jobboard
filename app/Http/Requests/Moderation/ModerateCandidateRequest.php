<?php

namespace App\Http\Requests\Moderation;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateCandidateRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'hidden' => FluentRule::boolean()->required(),
            'note' => FluentRule::string()->required()->max(1000),
        ];
    }
}
