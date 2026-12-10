<?php

namespace App\Http\Requests\ContentManagement;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class SendContactMessageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(120)->required(),
            'email' => Fields::email(254)->rfcCompliant()->required(),
            'message' => Fields::text(4000)->required(),
        ];
    }
}
