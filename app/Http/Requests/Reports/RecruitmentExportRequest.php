<?php

namespace App\Http\Requests\Reports;

use App\Enums\Reports\ExportFormat;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Enums\Reports\RecruitmentMetric;

use App\Http\Requests\Analytics\RecruitmentAnalyticsRequest;

use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentExportRequest extends RecruitmentAnalyticsRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => FluentRule::enum(ExportFormat::class)->nullable(),
            'group' => FluentRule::enum(RecruitmentReportGroup::class)->nullable(),
            'metrics' => FluentRule::array()->nullable()->between(1, count(RecruitmentMetric::cases()))
                ->each(FluentRule::enum(RecruitmentMetric::class)->required()->rule('distinct')),
        ];
    }
}
