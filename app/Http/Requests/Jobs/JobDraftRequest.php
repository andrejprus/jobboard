<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;

class JobDraftRequest extends FormRequest
{
    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return [
            'form' => ['present', 'array'],
            'revision' => [$patch ? 'required' : 'prohibited', 'integer', 'min:1'],
            'job_id' => [$patch ? 'prohibited' : 'nullable', 'integer', 'min:1'],
            'client_key' => [$patch ? 'prohibited' : 'nullable', 'uuid'],
            'company_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
