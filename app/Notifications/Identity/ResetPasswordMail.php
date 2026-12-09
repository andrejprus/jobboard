<?php

namespace App\Notifications\Identity;

use Illuminate\Auth\Notifications\ResetPassword;

final class ResetPasswordMail extends ResetPassword
{
    protected function resetUrl($notifiable): string
    {
        $path = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], absolute: false);

        return rtrim((string) config('app.frontend_url', config('app.url')), '/').$path;
    }
}
