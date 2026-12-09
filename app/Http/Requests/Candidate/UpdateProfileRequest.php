<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\ProfileInput;
use App\Support\Candidates\ProfileSchema;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateProfileRequest extends FormRequest
{
    private bool $strictLocale = false;

    public function authorize(): bool
    {
        return $this->user()->can('profile.own');
    }

    protected function prepareForValidation(): void
    {
        $this->strictLocale = $this->exists('preferred_locale');
        $this->replace(ProfileInput::profile($this->all()));
    }

    public function rules(): array
    {
        $rules = ProfileSchema::profileRules();
        if ($this->strictLocale) {
            $rules['locale'] = ['nullable', Rule::exists('managed_languages', 'code')->where('active', true)];
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): never
    {
        throw ValidationException::withMessages(ProfileInput::profileErrors($validator->errors()->toArray()));
    }
}
