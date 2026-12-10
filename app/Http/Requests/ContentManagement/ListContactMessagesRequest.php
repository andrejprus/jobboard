<?php

namespace App\Http\Requests\ContentManagement;

use App\Http\Requests\Support\PageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class ListContactMessagesRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => FluentRule::string()->sometimes()->in(['open', 'resolved'])];
    }

    public function showsResolved(): bool
    {
        return $this->validated('status') === 'resolved';
    }
}
