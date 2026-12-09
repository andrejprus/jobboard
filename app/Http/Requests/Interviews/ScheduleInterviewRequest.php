<?php

namespace App\Http\Requests\Interviews;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ScheduleInterviewRequest extends InterviewRequest
{
    public function rules(): array
    {
        return [
            'application_id' => Fields::id()->required(),
            ...parent::rules(),
            'status' => FluentRule::field()->prohibited(),
        ];
    }
}
