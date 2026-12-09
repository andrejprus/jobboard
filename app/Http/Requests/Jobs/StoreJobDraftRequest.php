<?php

namespace App\Http\Requests\Jobs;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class StoreJobDraftRequest extends JobDraftRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => Fields::id()->prohibited(),
            'job_id' => Fields::id()->nullable(),
            'client_key' => FluentRule::field()->nullable()->rule('uuid'),
        ];
    }
}
