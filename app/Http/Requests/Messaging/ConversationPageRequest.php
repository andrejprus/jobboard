<?php

namespace App\Http\Requests\Messaging;

use App\Http\Requests\Support\FeedCursor;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ConversationPageRequest extends ConversationRequest
{
    public function rules(): array
    {
        return [
            'include' => FluentRule::field()->missing(),
            'limit' => Fields::perPage()->nullable(),
            'cursor' => FeedCursor::rule(['created_at' => FeedCursor::timestamp(...), 'id' => FeedCursor::positiveId(...)]),
        ];
    }
}
