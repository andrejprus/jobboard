<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Rules\CandidateProfiles\ProfileSchema;
use SanderMuller\FluentValidation\FluentRule;

final class StoreProfileEntryRequest extends ProfileEntryPayloadRequest
{
    public function rules(): array
    {
        return [
            'type' => FluentRule::field()->required()->in(ProfileSchema::ENTRY_TYPES),
            ...parent::rules(),
        ];
    }
}
