<?php

namespace App\Enums\Companies;

enum SalaryPaymentFrequency: string
{
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';
    case Other = 'other';
}
