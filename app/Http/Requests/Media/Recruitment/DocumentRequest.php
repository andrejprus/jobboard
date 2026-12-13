<?php

namespace App\Http\Requests\Media\Recruitment;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

class DocumentRequest extends PageRequest
{
    public function messages(): array
    {
        return ['sha256.missing' => __('api_errors.bad_request')];
    }

    public function rules(): array
    {
        $rules = [
            ...parent::rules(),
            'company_id' => Fields::id()->sometimes(),
        ];
        foreach (['subject', 'owner', 'document', 'subject_type', 'subject_id', 'uploaded_by', 'job_id', 'candidate_id',
            'application_id', 'mime', 'path', 'size_bytes', 'sha256', 'sample_key', 'is_sample', 'public'] as $field) {
            $rules[$field] = FluentRule::field()->missing();
        }

        return $rules;
    }

    public function companyId(): ?int
    {
        return $this->safe()->integer('company_id') ?: null;
    }
}
