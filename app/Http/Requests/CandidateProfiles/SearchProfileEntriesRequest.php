<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Http\Requests\Support\PageRequest;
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
            'type' => FluentRule::enum(ProfileEntryType::class)->nullable(),
            'q' => Fields::text(150)->nullable(),
        ];
    }
}
