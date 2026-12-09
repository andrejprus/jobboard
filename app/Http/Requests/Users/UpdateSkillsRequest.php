<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateSkillsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'skills' => FluentRule::array()->present()->max(50)->each(FluentRule::integer()->distinct()->exists('skills', 'id')),
        ];
    }
}
