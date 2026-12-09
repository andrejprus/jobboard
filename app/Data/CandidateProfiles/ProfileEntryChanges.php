<?php

namespace App\Data\CandidateProfiles;

final readonly class ProfileEntryChanges
{
    /** @param list<string> $editableFields */
    public function __construct(public array $fields, private array $editableFields) {}

    public function applyTo(array $stored): array
    {
        return array_replace(array_intersect_key($stored, array_flip($this->editableFields)), $this->fields);
    }
}
