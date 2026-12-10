<?php

namespace App\Http\Requests\Resumes;

use App\Rules\Resumes\ResumeFields;
use SanderMuller\FluentValidation\FluentRule;

final class StoreResumeRequest extends ResumeDocumentRequest
{
    protected function metadata(): array
    {
        return [
            'title' => ResumeFields::title()->required(),
            'language' => ResumeFields::catalogLanguage(requireKnown: true)->required(),
            'visibility' => ResumeFields::visibility()->sometimes(),
            'is_default' => FluentRule::boolean()->sometimes(),
        ];
    }
}
