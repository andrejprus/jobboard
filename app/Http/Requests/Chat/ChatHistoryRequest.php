<?php

namespace App\Http\Requests\Chat;

use App\Validation\Fields;

final class ChatHistoryRequest extends ConversationRequest
{
    public function rules(): array
    {
        return [
            'before' => Fields::id()->nullable()->prohibits('after'),
            'after' => Fields::id()->nullable()->prohibits('before'),
            'limit' => Fields::perPage()->nullable(),
        ];
    }
}
