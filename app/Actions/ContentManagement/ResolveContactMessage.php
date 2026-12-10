<?php

namespace App\Actions\ContentManagement;

use App\Models\ContentManagement\ContactMessage;

final class ResolveContactMessage
{
    public function handle(ContactMessage $message): ContactMessage
    {
        ContactMessage::query()->whereKey($message->id)->whereNull('resolved_at')->update(['resolved_at' => now()]);

        return $message->refresh();
    }
}
