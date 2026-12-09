<?php

namespace App\Http\Requests\Interviews;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateInterviewRequest extends InterviewRequest
{
    public function rules(): array
    {
        return [
            'application_id' => Fields::id()->prohibited(),
            ...parent::rules(),
            'status' => FluentRule::field()->sometimes()->in(['invited', 'cancelled', 'completed']),
        ];
    }
}
