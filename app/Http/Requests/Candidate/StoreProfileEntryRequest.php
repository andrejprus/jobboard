<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\ProfileSchema;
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
