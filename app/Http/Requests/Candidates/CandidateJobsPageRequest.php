<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Jobs\JobDiscoveryRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class CandidateJobsPageRequest extends JobDiscoveryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => Fields::page()->sometimes(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function pageNumber(): int
    {
        return $this->safe()->integer('page', 1);
    }
}
