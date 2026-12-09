<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\ProfileSchema;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('profile.own');
    }

    public function rules(): array
    {
        return ProfileSchema::profileRules();
    }
}
