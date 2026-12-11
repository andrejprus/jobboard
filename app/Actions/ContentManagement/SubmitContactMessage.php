<?php

namespace App\Actions\ContentManagement;

use App\Data\ContentManagement\ContactDetails;
use App\Models\ContentManagement\ContactMessage;

final class SubmitContactMessage
{
    public function handle(ContactDetails $details): void
    {
        ContactMessage::query()->create([
            'name' => $details->name, 'email' => $details->email, 'message' => $details->message,
            'category' => $details->category, 'subject' => $details->subject,
            'privacy_accepted_at' => $details->privacyAccepted ? now() : null,
        ]);
    }
}
