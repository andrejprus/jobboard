<?php

namespace App\Http\Requests\Jobs;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class DeleteJobDraftRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'revision' => Fields::id()->required(),
        ];
    }
}
