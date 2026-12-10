<?php

namespace App\Http\Requests\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Rules\Fields;
use Illuminate\Validation\Rules\Enum;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateInterviewRequest extends InterviewRequest
{
    public function rules(): array
    {
        return [
            'application_id' => Fields::id()->prohibited(),
            ...parent::rules(),
            'status' => FluentRule::enum(
                InterviewStatus::class,
                static fn (Enum $rule) => $rule->only([InterviewStatus::Invited, InterviewStatus::Cancelled, InterviewStatus::Completed]),
            )->sometimes(),
        ];
    }
}
