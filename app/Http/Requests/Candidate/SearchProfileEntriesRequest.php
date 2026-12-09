<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\ProfileSchema;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SearchProfileEntriesRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => FluentRule::field()->nullable()->in(ProfileSchema::ENTRY_TYPES),
        ];
    }
}
