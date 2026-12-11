<?php

namespace App\Enums\Companies;

enum SalaryReviewFrequency: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Semiannually = 'semiannually';
    case Annually = 'annually';
    case Irregularly = 'irregularly';
    case Unspecified = 'unspecified';
}
