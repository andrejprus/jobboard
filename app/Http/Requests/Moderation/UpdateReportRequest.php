<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Moderation\ReportPriority;
use App\Enums\Moderation\ReportStatus;
use App\Models\Users\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateReportRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'status' => FluentRule::enum(ReportStatus::class)->sometimes(),
            'resolution_note' => FluentRule::string()->requiredIf('status', ReportStatus::Resolved->value, ReportStatus::Dismissed->value)->nullable()->max(1000),
            'assignee_id' => FluentRule::integer()->sometimes()->nullable()->min(1),
            'priority' => FluentRule::enum(ReportPriority::class)->sometimes(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $assigneeId = $validator->validated()['assignee_id'] ?? null;
            if ($assigneeId === null) {
                return;
            }

            $assignee = User::query()->whereKey($assigneeId)->where('is_admin', true)->whereNull('blocked_at')->first();
            if ($assignee === null) {
                $validator->errors()->add('assignee_id', __('validation.exists', [
                    'attribute' => $validator->getDisplayableAttribute('assignee_id'),
                ]));
            } elseif (! $assignee->can('admin.moderation')) {
                $validator->errors()->add('assignee_id', __('admin_validation.assignee_cannot_moderate'));
            }
        }];
    }
}
