<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Rules\CandidateProfiles\ValidImageFile;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreAvatarRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'avatar' => ValidImageFile::rule()->required(),
        ];
    }
}
