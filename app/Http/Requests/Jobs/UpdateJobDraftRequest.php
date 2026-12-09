<?php

namespace App\Http\Requests\Jobs;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateJobDraftRequest extends JobDraftRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => Fields::id()->required(),
            'job_id' => Fields::id()->prohibited(),
            'client_key' => FluentRule::field()->prohibited()->rule('uuid'),
        ];
    }
}
