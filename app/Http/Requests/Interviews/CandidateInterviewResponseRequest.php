<?php

namespace App\Http\Requests\Interviews;

use App\Enums\Interviews\InterviewResponse;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CandidateInterviewResponseRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'status' => FluentRule::enum(InterviewResponse::class)->required(),
            'proposed_at' => FluentRule::date()->nullable()->requiredIf('status', InterviewResponse::RescheduleRequested->value)->after('now'),
        ];
    }
}
