<?php

namespace App\Http\Requests\Employer;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CandidateInterviewResponseRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'status' => FluentRule::field()->required()->in(['accepted', 'declined', 'reschedule_requested']),
            'proposed_at' => FluentRule::date()->nullable()->requiredIf('status', 'reschedule_requested')->after('now'),
        ];
    }
}
