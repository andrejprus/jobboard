<?php

namespace App\Http\Requests\Resumes;

use App\Http\Requests\Companies\CompanyFilterRequest;
use SanderMuller\FluentValidation\FluentRule;

final class ResumePreviewRequest extends CompanyFilterRequest
{
    protected function prepareForValidation(): void
    {
        $preview = $this->input('preview');
        if (is_string($preview)) {
            $this->merge(['preview' => filter_var($preview, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $preview]);
        }
    }

    public function rules(): array
    {
        $company = $this->route('grant') === null ? [] : parent::rules();

        return [
            ...$company,
            'include' => FluentRule::field()->missing(),
            'preview' => FluentRule::boolean()->nullable(),
        ];
    }

    public function preview(): bool
    {
        return (bool) $this->validated('preview');
    }
}
