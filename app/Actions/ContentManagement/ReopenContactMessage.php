<?php

namespace App\Actions\ContentManagement;

use App\Models\ContentManagement\ContactMessage;

final class ReopenContactMessage
{
    public function handle(ContactMessage $message): ContactMessage
    {
        ContactMessage::query()->whereKey($message)->whereNotNull('resolved_at')->update(['resolved_at' => null]);

        return $message->refresh();
    }
}
