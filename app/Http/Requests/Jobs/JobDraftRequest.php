<?php

namespace App\Http\Requests\Jobs;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

class JobDraftRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $patch = $this->isMethod('PATCH');

        return [
            'form' => FluentRule::array()
                ->present(),
            'revision' => [$patch ? 'required' : 'prohibited', 'integer', 'min:1'],
            'job_id' => [$patch ? 'prohibited' : 'nullable', 'integer', 'min:1'],
            'client_key' => [$patch ? 'prohibited' : 'nullable', 'uuid'],
            'company_id' => FluentRule::integer()
                ->sometimes()
                ->required()
                ->min(1),
        ];
    }
}
