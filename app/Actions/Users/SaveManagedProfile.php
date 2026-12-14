<?php

namespace App\Actions\Users;

use App\Data\Users\ManagedAccountFields;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\JobCategories\OccupationPath;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class SaveManagedProfile
{
    /** Called under the account lock. Never create candidate data for another cabinet. */
    public function handle(User $account, ManagedAccountFields $fields): bool
    {
        if (! $account->isSeeker()) {
            if ($fields->profile !== []) {
                throw ValidationException::withMessages(['profile' => __('validation.prohibited', ['attribute' => 'profile'])]);
            }

            return false;
        }

        $profile = $account->careerProfile()->lockForUpdate()->firstOrNew();
        $stored = $profile->data ?? [];
        $changes = [...$fields->profile, ...Arr::only($fields->identity, ['first_name', 'last_name', 'country_code'])];
        if (array_key_exists('preferred_locale', $fields->identity)) {
            $changes['locale'] = $fields->identity['preferred_locale'];
        }
        if (isset($changes['preferences'])) {
            $changes['preferences'] = array_replace($stored['preferences'] ?? [], $changes['preferences']);
        }
        try {
            $changes = OccupationPath::codes($changes, $stored);
            $profile->data = ProfileTaxonomy::withLocation(array_replace($stored, $changes), $changes, $stored);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[$key === 'country_code' ? $key : 'profile.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        if (! $profile->isDirty()) {
            return false;
        }
        $profile->save();

        return true;
    }
}
