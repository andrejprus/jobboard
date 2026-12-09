<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Analytics\RecruitmentAnalyticsRequest;

use App\Rules\Reports\RecruitmentReportDefinition;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentExportRequest extends RecruitmentAnalyticsRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => FluentRule::field()->nullable()->in(['json', 'csv', 'xlsx', 'pdf']),
            'group' => FluentRule::field()->nullable()->in(['summary', 'month', 'job', 'source']),
            'metrics' => FluentRule::array()->nullable()->between(1, count(RecruitmentReportDefinition::METRICS))
                ->each(FluentRule::field()->required()->rule('distinct')->in(array_keys(RecruitmentReportDefinition::METRICS))),
        ];
    }
}
