<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Http\Requests\Support\PageRequest;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class SearchProfileEntriesRequest extends PageRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => FluentRule::field()->nullable()->in(ProfileSchema::ENTRY_TYPES),
            'q' => Fields::text(150)->nullable(),
        ];
    }
}
