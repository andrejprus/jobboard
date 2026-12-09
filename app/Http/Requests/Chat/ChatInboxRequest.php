<?php

namespace App\Http\Requests\Chat;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class ChatInboxRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'search' => Fields::text(150)->nullable(),
            'company_id' => Fields::id()->nullable(),
        ];
    }
}
