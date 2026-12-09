<?php

namespace App\Http\Requests\Messaging;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ChatInboxRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'search' => Fields::text(150)->nullable(),
            'company_id' => Fields::id()->nullable(),
        ];
    }
}
