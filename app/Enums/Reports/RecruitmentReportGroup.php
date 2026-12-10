<?php

namespace App\Enums\Reports;

enum RecruitmentReportGroup: string
{
    case Summary = 'summary';
    case Month = 'month';
    case Job = 'job';
    case Source = 'source';
}
