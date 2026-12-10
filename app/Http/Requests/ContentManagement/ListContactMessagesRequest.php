<?php

namespace App\Http\Requests\ContentManagement;

use App\Enums\ContentManagement\ContactMessageStatus;
use App\Http\Requests\Support\PageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class ListContactMessagesRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => FluentRule::enum(ContactMessageStatus::class)->sometimes()];
    }

    public function showsResolved(): bool
    {
        return $this->validated('status') === ContactMessageStatus::Resolved->value;
    }
}
