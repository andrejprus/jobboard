<?php

namespace App\Enums\Localization;

use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\Companies\CompanySize;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Resumes\ResumeTemplate;
use App\Enums\Resumes\ResumeVisibility;
use ArchTech\Enums\Values;
use BackedEnum;

enum PublicEnumGroup: string
{
    use Values;

    case CompanySize = 'company_size';
    case JobSearchStatus = 'job_search_status';
    case JobSearchSort = 'job_search_sort';
    case JobWorkMode = 'work_mode';
    case LanguageProficiency = 'language_proficiency';
    case ResumeTemplate = 'resume_template';
    case ResumeVisibility = 'resume_visibility';
    case SalaryPeriod = 'salary_period';

    /** @return list<BackedEnum> */
    public function choices(): array
    {
        return match ($this) {
            self::CompanySize => CompanySize::cases(),
            self::JobSearchStatus => JobSearchStatus::cases(),
            self::JobSearchSort => JobSearchSort::cases(),
            self::JobWorkMode => JobWorkMode::cases(),
            self::LanguageProficiency => LanguageProficiency::cases(),
            self::ResumeTemplate => ResumeTemplate::cases(),
            self::ResumeVisibility => ResumeVisibility::canonicalCases(),
            self::SalaryPeriod => SalaryPeriod::cases(),
        };
    }

    public function translationKey(BackedEnum $choice): string
    {
        return 'enums.'.$this->value.'.'.strtolower((string) $choice->value);
    }
}
