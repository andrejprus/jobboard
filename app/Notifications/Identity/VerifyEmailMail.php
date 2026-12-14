<?php

namespace App\Notifications\Identity;

use App\Services\Localization\ManagedLanguage;
use App\Support\PageAddress;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

final class VerifyEmailMail extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $mailer = config('mail.verification_mailer') ?: config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport');
        if (in_array($transport, ['log', 'failover'], true) || ($transport === 'array' && ! app()->runningUnitTests())) {
            throw new \LogicException('A delivery transport is required for account verification.');
        }

        $translator = app(ManagedLanguage::class)->translatorFor($this->locale ?? app()->getLocale());
        $expires = now()->addMinutes(config('auth.verification.expire', 60));
        $path = URL::temporarySignedRoute('verification.verify', $expires, [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);

        return (new MailMessage)
            ->mailer($mailer)
            ->markdown('emails.identity', [
                'mailTranslator' => $translator,
                'activation' => [
                    'role' => $translator->get('enums.cabinet.'.$notifiable->cabinet().'.label'),
                    'expiry' => $translator->get('notifications.verify_email.expiry', ['time' => $expires->utc()->format('Y-m-d H:i').' UTC']),
                ],
            ])
            ->subject($translator->get('notifications.verify_email.subject'))
            ->line($translator->get('notifications.verify_email.instructions'))
            ->action($translator->get('notifications.verify_email.action'), rtrim((string) config('app.url'), '/').PageAddress::encode($path))
            ->line($translator->get('notifications.verify_email.unrequested'));
    }
}
