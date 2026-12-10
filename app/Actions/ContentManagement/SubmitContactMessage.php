<?php

namespace App\Actions\ContentManagement;

use App\Models\ContentManagement\ContactMessage;

final class SubmitContactMessage
{
    public function handle(string $name, string $email, string $message): void
    {
        ContactMessage::query()->create(compact('name', 'email', 'message'));
    }
}
