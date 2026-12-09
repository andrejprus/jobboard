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
            'status' => FluentRule::field()->required()->in(array_column(InterviewResponse::cases(), 'value')),
            'proposed_at' => FluentRule::date()->nullable()->requiredIf('status', 'reschedule_requested')->after('now'),
        ];
    }
}
