<?php

namespace App\Enums\Identity;

enum UserRole: string
{
    case Seeker = 'seeker';
    case Employer = 'employer';

    public function cabinet(): Cabinet
    {
        return match ($this) {
            self::Seeker => Cabinet::Candidate,
            self::Employer => Cabinet::Employer,
        };
    }
}
