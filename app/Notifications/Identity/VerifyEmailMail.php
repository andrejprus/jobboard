<?php

namespace App\Notifications\Identity;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\URL;

final class VerifyEmailMail extends VerifyEmail
{
    protected function verificationUrl($notifiable): string
    {
        $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);

        return rtrim((string) config('app.url'), '/').$path;
    }
}
