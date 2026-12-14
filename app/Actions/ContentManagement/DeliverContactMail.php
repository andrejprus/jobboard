<?php

namespace App\Actions\ContentManagement;

use App\Models\ContentManagement\ContactMessage;
use App\Notifications\ContentManagement\ContactMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class DeliverContactMail
{
    public function handle(int $id): void
    {
        $recipient = config('mail.contact_to');
        if (blank($recipient)) {
            return;
        }

        // Claim in one write. Never keep a database transaction open over SMTP.
        $lease = now()->addMinutes(10);
        $claimed = ContactMessage::query()->whereKey($id)->whereNull('mail_delivered_at')
            ->where('mail_next_attempt_at', '<=', now())->update(['mail_next_attempt_at' => $lease]);
        if (! $claimed) {
            return;
        }
        $message = ContactMessage::query()->findOrFail($id);
        $attempt = $message->mail_attempts + 1;
        $sent = false;
        try {
            $mailer = config('mail.contact_mailer');
            $transport = config('mail.mailers.'.$mailer.'.transport');
            $allowed = $transport === 'smtp' || (app()->runningUnitTests() && $transport === 'array');
            if ($allowed && is_string($recipient) && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $sent = Mail::mailer($mailer)->to($recipient)->send(new ContactMail($message)) !== null;
            }
        } catch (Throwable) {
            // The SMTP exception may contain a private address or the message body.
        }
        if (! $sent) {
            Log::warning('Contact mail delivery deferred.');
        }
        ContactMessage::query()->whereKey($id)->whereNull('mail_delivered_at')
            ->where('mail_next_attempt_at', $lease)->update([
                'mail_attempts' => $attempt,
                'mail_next_attempt_at' => $sent ? null : now()->addMinutes(min(360, 5 * (2 ** min($attempt - 1, 7)))),
                'mail_delivered_at' => $sent ? now() : null,
            ]);
    }

    public function retryDue(): void
    {
        if (blank(config('mail.contact_to'))) {
            return;
        }
        $pending = ContactMessage::query()->select('id')->whereNull('mail_delivered_at')
            ->where('mail_next_attempt_at', '<=', now())->lazyById(100);
        foreach ($pending as $message) {
            $this->handle($message->id);
        }
    }
}
