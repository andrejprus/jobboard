<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Jobs\JobFormValidation;

abstract class JobDraftRequest extends CompanyFilterRequest
{
    protected function prepareForValidation(): void
    {
        $form = $this->input('form');
        if (is_array($form)) {
            $this->merge(['form' => JobFormValidation::normalize($form)]);
        }
    }

    public function rules(): array
    {
        return [...parent::rules(), ...JobFormValidation::draftRules()];
    }

    public function draftForm(): array
    {
        return JobFormValidation::prepareValidatedDraft($this->validated('form'));
    }
}
