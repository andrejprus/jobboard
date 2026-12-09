<?php

namespace App\Http\Requests\Moderation;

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
            'status' => FluentRule::field()->sometimes()->in(['open', 'resolved', 'dismissed']),
            'resolution_note' => FluentRule::string()->requiredIf('status', 'resolved', 'dismissed')->nullable()->max(1000),
            'assignee_id' => FluentRule::integer()->sometimes()->nullable()->min(1),
            'priority' => FluentRule::field()->sometimes()->in(['low', 'normal', 'high', 'urgent']),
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
