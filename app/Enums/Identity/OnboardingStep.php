<?php

namespace App\Enums\Identity;

enum OnboardingStep: string
{
    case Identity = 'identity';
    case Profession = 'profession';
    case Skills = 'skills';
    case Location = 'location';
    case Preferences = 'preferences';
    case Salary = 'salary';
    case Resume = 'resume';
    case Privacy = 'privacy';
    case Company = 'company';
    case Legal = 'legal';
    case Office = 'office';
    case Industry = 'industry';
    case Size = 'size';
    case Logo = 'logo';
    case Description = 'description';
    case Team = 'team';
    case Verification = 'verification';
    case Vacancy = 'vacancy';

    /** @return list<self> */
    public static function forCabinet(Cabinet $cabinet): array
    {
        return match ($cabinet) {
            Cabinet::Candidate => [self::Identity, self::Profession, self::Skills, self::Location, self::Preferences, self::Salary, self::Resume, self::Privacy],
            Cabinet::Employer => [self::Company, self::Legal, self::Office, self::Industry, self::Size, self::Logo, self::Description, self::Team, self::Verification, self::Vacancy],
            Cabinet::Admin => [],
        };
    }

    public function required(): bool
    {
        return in_array($this, [self::Identity, self::Company], true);
    }
}
