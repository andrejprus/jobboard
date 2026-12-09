<?php

namespace App\Http\Requests\Users;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class SearchSkillsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'query' => Fields::text(100)->nullable(),
        ];
    }
}
