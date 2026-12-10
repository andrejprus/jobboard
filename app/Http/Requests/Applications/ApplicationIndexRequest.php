<?php

namespace App\Http\Requests\Applications;

use App\Enums\Applications\CandidateApplicationGroup;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ApplicationIndexRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'job_id' => Fields::id()->sometimes()->required(),
            'application_id' => Fields::id()->sometimes()->required(),
            'status_group' => FluentRule::field()->sometimes()->required()->enum(CandidateApplicationGroup::class),
        ];
    }
}
