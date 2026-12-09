<?php

namespace App\Http\Requests\Users;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class CreateSkillRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(100)->required()->unique('skills', 'name'),
        ];
    }
}
