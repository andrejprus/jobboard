<?php

namespace App\Http\Requests\Chat;

use SanderMuller\FluentValidation\FluentRule;

final class BlockContactRequest extends ConversationRequest
{
    public function rules(): array
    {
        return ['blocked' => FluentRule::boolean()->required()];
    }
}
