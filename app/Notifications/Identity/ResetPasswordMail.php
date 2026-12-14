<?php

namespace App\Notifications\Identity;

use App\Services\Localization\ManagedLanguage;
use App\Support\PageAddress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

final class ResetPasswordMail extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        $expires = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');
        $translator = app(ManagedLanguage::class)->translatorFor($this->locale ?? app()->getLocale());

        return (new MailMessage)
            ->markdown('emails.identity', ['mailTranslator' => $translator])
            ->subject($translator->get('notifications.reset_password.subject'))
            ->line($translator->get('notifications.reset_password.instructions'))
            ->action($translator->get('notifications.reset_password.action'), $url)
            ->line($translator->choice('notifications.reset_password.expiry', $expires))
            ->line($translator->get('notifications.reset_password.unrequested'));
    }

    protected function resetUrl($notifiable): string
    {
        $path = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], absolute: false);

        return rtrim((string) config('app.frontend_url', config('app.url')), '/').PageAddress::encode($path);
    }
}
