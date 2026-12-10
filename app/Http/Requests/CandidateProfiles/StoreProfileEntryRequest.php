<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Rules\CandidateProfiles\ProfileSchema;
use SanderMuller\FluentValidation\FluentRule;

final class StoreProfileEntryRequest extends ProfileEntryPayloadRequest
{
    public function rules(): array
    {
        return [
            'type' => FluentRule::enum(ProfileEntryType::class)->required(),
            ...parent::rules(),
        ];
    }
}
