<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;

final class UpdateProfileEntryRequest extends ProfileEntryPayloadRequest
{
    private ProfileEntry $profileEntry;

    protected function prepareForValidation(): void
    {
        $this->profileEntry = ProfileEntry::query()
            ->where('user_id', $this->user()->id)
            ->findOrFail((int) $this->route('id'));

        parent::prepareForValidation();
    }

    public function entry(): ProfileEntry
    {
        return $this->profileEntry;
    }

    protected function existingEntry(): ProfileEntry
    {
        return $this->entry();
    }
}
