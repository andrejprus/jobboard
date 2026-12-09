<?php

namespace App\Http\Requests\Interviews;

use App\Http\Requests\Support\PageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class CandidateInterviewIndexRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'application_id' => FluentRule::integer()->nullable()->min(1),
            'interview_id' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
