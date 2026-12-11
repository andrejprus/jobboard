<?php

namespace App\Enums\Companies;

enum CompanyContactKind: string
{
    case GeneralEmail = 'general_email';
    case GeneralPhone = 'general_phone';
    case HrEmail = 'hr_email';
    case HrPhone = 'hr_phone';
    case RecruitmentEmail = 'recruitment_email';
    case RecruitmentPhone = 'recruitment_phone';
    case SupportEmail = 'support_email';
    case SupportPhone = 'support_phone';
}
