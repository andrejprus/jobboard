<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class FileReportRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'target_type' => FluentRule::field()->required()->rule(Rule::enum(ReportTarget::class)->only(ReportTarget::REPORTABLE)),
            'target_id' => FluentRule::integer()->required()->min(1),
            'reason' => FluentRule::field()->required()->rule(Rule::enum(ReportReason::class)),
            'details' => FluentRule::string()->nullable()->max(2000),
            'company_id' => FluentRule::integer()->sometimes()->min(1),
        ];
    }
}
