<?php

namespace App\Enums\CompanyTeams;

enum TeamMemberRole: string
{
    case CompanyOwner = 'company_owner';
    case CompanyAdministrator = 'company_administrator';
    case HrManager = 'hr_manager';
    case Recruiter = 'recruiter';
    case HiringManager = 'hiring_manager';
    case Interviewer = 'interviewer';
    case Viewer = 'viewer';
}
