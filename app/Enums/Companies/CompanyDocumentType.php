<?php

namespace App\Enums\Companies;

enum CompanyDocumentType: string
{
    case Presentation = 'presentation';
    case Brochure = 'brochure';
    case Registration = 'registration_document';
    case BusinessLicense = 'business_license';
    case TaxRegistration = 'tax_registration_document';
    case Verification = 'verification_document';
    case Certificate = 'certificate';
    case Policy = 'policy';
    case Recruitment = 'recruitment_document';
    case Onboarding = 'onboarding_document';
    case Report = 'report';
    case ContractTemplate = 'contract_template';
    case Other = 'other';

    public function mayPublish(): bool
    {
        return in_array($this, [self::Presentation, self::Brochure, self::Certificate, self::Policy, self::Recruitment], true);
    }

    public function isLegalEvidence(): bool
    {
        return in_array($this, [self::Registration, self::BusinessLicense, self::TaxRegistration, self::Verification], true);
    }

    public function allowsVisibility(CompanyDocumentVisibility $visibility): bool
    {
        return match ($visibility) {
            CompanyDocumentVisibility::Public => $this->mayPublish(),
            CompanyDocumentVisibility::Members, CompanyDocumentVisibility::Recruiters => ! $this->isLegalEvidence(),
            CompanyDocumentVisibility::Administrators, CompanyDocumentVisibility::Private => true,
        };
    }
}
