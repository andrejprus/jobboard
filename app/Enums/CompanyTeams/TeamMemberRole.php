<?php

namespace App\Enums\CompanyTeams;

enum TeamMemberRole: string
{
    case CompanyOwner = 'company_owner';
    case CompanyAdministrator = 'company_administrator';
    case Director = 'director';
    case Analyst = 'analyst';
    case HrManager = 'hr_manager';
    case Recruiter = 'recruiter';
    case HiringManager = 'hiring_manager';
    case Interviewer = 'interviewer';
    case Viewer = 'viewer';

    /** @return list<self> */
    public static function delegable(): array
    {
        return [self::CompanyAdministrator, self::Director, self::Analyst, self::HrManager, self::Recruiter, self::HiringManager, self::Interviewer, self::Viewer];
    }

    /** @return list<self> */
    public static function assignedOnly(): array
    {
        return [self::Recruiter, self::HiringManager, self::Interviewer, self::Viewer];
    }

    public function isAssignedOnly(): bool
    {
        return in_array($this, self::assignedOnly(), true);
    }
}
