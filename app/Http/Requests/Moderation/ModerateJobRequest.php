<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Jobs\JobModerationDecision;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ModerateJobRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'action' => FluentRule::field()->required()->in(array_column(JobModerationDecision::cases(), 'value')),
            'note' => FluentRule::string()->requiredIf('action', 'reject', 'request_corrections', 'hide', 'archive')->nullable()->max(1000),
        ];
    }
}
