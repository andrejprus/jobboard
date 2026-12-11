<?php

namespace App\Enums\Companies;

enum CompanyLanguageUsage: string
{
    case InternalCommunication = 'internal_communication';
    case CustomerCommunication = 'customer_communication';
    case Recruitment = 'recruitment';
    case Documentation = 'documentation';
    case Management = 'management';
    case InternationalOperations = 'international_operations';
}
