<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use App\Enums\Moderation\ReportTarget;
use App\Models\Users\User;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class ManageReportRequest extends UpdateReportRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'reporter_id' => FluentRule::integer()->required()->min(1)->rule(Rule::exists(User::class, 'id')->whereNull('account_deleted_at')),
            'target_type' => FluentRule::field()->required()->rule(Rule::enum(ReportTarget::class)->only(ReportTarget::REPORTABLE)),
            'target_id' => FluentRule::integer()->required()->min(1),
            'details' => FluentRule::string()->nullable()->max(2000),
            'reason' => FluentRule::enum(ReportReason::class)->required(),
            'status' => FluentRule::enum(ReportStatus::class)->required(),
            'resolved_by' => FluentRule::field()->prohibited(),
            'resolved_at' => FluentRule::field()->prohibited(),
        ];
    }
}
