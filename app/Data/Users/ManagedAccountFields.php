<?php

namespace App\Data\Users;

use App\Services\Settings\CandidatePrivacy;
use Illuminate\Support\Arr;

final readonly class ManagedAccountFields
{
    public const CONTACTS = ['contact_email', ...CandidatePrivacy::CONTACTS];

    public array $identity;

    public array $profile;

    public ?string $justification;

    public function __construct(array $validated)
    {
        $this->identity = [
            ...Arr::only($validated, ['first_name', 'last_name', 'email', 'preferred_locale', 'country_code']),
            'name' => $validated['first_name'].' '.$validated['last_name'],
        ];
        $this->profile = $validated['profile'] ?? [];
        $this->justification = $validated['justification'] ?? null;
    }

    public function changesContacts(): bool
    {
        return array_intersect(array_keys($this->profile), self::CONTACTS) !== [];
    }
}
