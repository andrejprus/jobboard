<?php

namespace App\Actions\Identity;

use App\Models\Users\User;
use App\Services\Identity\AuthenticationAttempts;
use App\Services\Identity\BrowserSessions;
use App\Support\Identity\AccountEmail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PasswordRecovery
{
    public function __construct(private readonly AuthenticationAttempts $attempts, private readonly BrowserSessions $sessions) {}

    public function send(string $email, ?string $ip): void
    {
        $this->attempts->take('forgot', $email, $ip, perSource: 15, perAccount: 3, decaySeconds: 300);

        $email = AccountEmail::query($email)->value('email') ?? AccountEmail::normalize($email);
        try {
            Password::sendResetLink(['email' => $email]);
        } catch (Throwable $failure) {
            logger()->warning('Password recovery notification failed.', ['type' => $failure::class]);
        }
    }

    public function reset(#[\SensitiveParameter] array $data, ?string $ip): User
    {
        $this->attempts->take('reset', $data['email'], $ip, perSource: 25, perAccount: 8, decaySeconds: 300);
        $data['email'] = AccountEmail::query($data['email'])->value('email') ?? AccountEmail::normalize($data['email']);
        $passwordHash = Hash::make($data['password']);

        $updated = null;
        $status = DB::transaction(function () use ($data, $passwordHash, &$updated) {
            return Password::reset($data, function (User $user) use ($passwordHash, &$updated) {
                $user->forceFill(['password' => $passwordHash])->setRememberToken(Str::random(60));
                $user->save();
                $this->sessions->revokeAll($user);
                $updated = $user;
            });
        }, attempts: 3);

        if ($status !== Password::PASSWORD_RESET || $updated === null) {
            throw ValidationException::withMessages(['email' => [__('jobboard_validation.invalid_password_reset')]]);
        }

        event(new PasswordReset($updated));

        return $updated;
    }
}
