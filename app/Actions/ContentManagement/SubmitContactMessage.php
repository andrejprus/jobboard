<?php

namespace App\Actions\ContentManagement;

use App\Data\ContentManagement\ContactDetails;
use App\Models\ContentManagement\ContactMessage;
use Illuminate\Support\Facades\DB;

final class SubmitContactMessage
{
    public function __construct(private readonly DeliverContactMail $delivery) {}

    public function handle(ContactDetails $details): void
    {
        $message = new ContactMessage([
            'name' => $details->name, 'email' => $details->email, 'message' => $details->message,
            'category' => $details->category, 'subject' => $details->subject,
            'privacy_accepted_at' => $details->privacyAccepted ? now() : null,
        ]);
        if (filled(config('mail.contact_to'))) {
            $message->mail_next_attempt_at = now()->toImmutable();
            $message->mail_locale = app()->getLocale();
        }
        $message->saveOrFail();
        if ($message->mail_next_attempt_at !== null) {
            DB::afterCommit(fn () => $this->delivery->handle($message->id));
        }
    }
}
