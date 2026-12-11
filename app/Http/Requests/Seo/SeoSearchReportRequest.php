<?php

namespace App\Http\Requests\Seo;

use App\Services\Seo\Indexing\SearchConsoleReport;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SeoSearchReportRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['report' => FluentRule::enum(SearchConsoleReport::class)->required()];
    }

    public function attributes(): array
    {
        return ['report' => __('seo_admin.search.report')];
    }
}
