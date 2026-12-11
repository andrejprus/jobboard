<?php

namespace App\Enums\Companies;

enum SalaryTransparency: string
{
    case AlwaysDisclosed = 'always_disclosed';
    case PartiallyDisclosed = 'partially_disclosed';
    case DisclosedDuringRecruitment = 'disclosed_during_recruitment';
    case NotDisclosed = 'not_disclosed';
    case Unspecified = 'unspecified';
}
