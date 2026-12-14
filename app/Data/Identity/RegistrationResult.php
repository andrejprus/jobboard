<?php

namespace App\Data\Identity;

use App\Models\Users\User;

final class RegistrationResult
{
    public bool $verificationFailed = false;

    public function __construct(public readonly User $user) {}
}
