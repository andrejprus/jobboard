<?php

namespace App\Http\Requests\Candidate;

use App\Validation\Career\ResumeFields;
use SanderMuller\FluentValidation\FluentRule;

final class StoreResumeRequest extends ResumeDocumentRequest
{
    protected function metadata(): array
    {
        return [
            'title' => ResumeFields::title()->required(),
            'language' => ResumeFields::language()->required(),
            'visibility' => ResumeFields::visibility()->sometimes(),
            'is_default' => FluentRule::boolean()->sometimes(),
        ];
    }
}
