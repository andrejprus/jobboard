<?php

namespace App\Http\Requests\Skills;

use App\Models\Skills\Skill;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class CreateSkillRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(100)->required()->unique(Skill::class, 'name'),
        ];
    }
}
