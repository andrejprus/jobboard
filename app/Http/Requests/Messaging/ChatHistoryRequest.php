<?php

namespace App\Http\Requests\Messaging;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ChatHistoryRequest extends ConversationRequest
{
    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'before' => Fields::id()->nullable()->prohibits('after'),
            'after' => Fields::id()->nullable()->prohibits('before'),
            'limit' => Fields::perPage()->nullable(),
        ];
    }
}
