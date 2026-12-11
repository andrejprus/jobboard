<?php

namespace App\Enums\Companies;

enum CompanyType: string
{
    case PrivateCompany = 'private_company';
    case PublicCompany = 'public_company';
    case GovernmentOrganization = 'government_organization';
    case MunicipalOrganization = 'municipal_organization';
    case NonprofitOrganization = 'nonprofit_organization';
    case EducationalInstitution = 'educational_institution';
    case HealthcareInstitution = 'healthcare_institution';
    case InternationalOrganization = 'international_organization';
    case SelfEmployed = 'self_employed';
    case RecruitmentAgency = 'recruitment_agency';
    case StaffingAgency = 'staffing_agency';
    case Other = 'other';
}
