<?php

namespace App\Notifications\Identity;

use App\Services\Localization\ManagedLanguage;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

final class VerifyEmailMail extends VerifyEmail
{
    protected function buildMailMessage($url): MailMessage
    {
        $translator = app(ManagedLanguage::class)->translatorFor($this->locale ?? app()->getLocale());

        return (new MailMessage)
            ->markdown('emails.identity', ['mailTranslator' => $translator])
            ->subject($translator->get('notifications.verify_email.subject'))
            ->line($translator->get('notifications.verify_email.instructions'))
            ->action($translator->get('notifications.verify_email.action'), $url)
            ->line($translator->get('notifications.verify_email.unrequested'));
    }

    protected function verificationUrl($notifiable): string
    {
        $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);

        return rtrim((string) config('app.url'), '/').$path;
    }
}
