<?php

namespace App\Enums\Jobs;

enum JobSearchSort: string
{
    case Relevance = 'relevance';
    case Latest = 'latest';
    case Oldest = 'oldest';
    case SalaryAsc = 'salary_asc';
    case SalaryDesc = 'salary_desc';

    public function sortsSalary(): bool
    {
        return $this === self::SalaryAsc || $this === self::SalaryDesc;
    }
}
