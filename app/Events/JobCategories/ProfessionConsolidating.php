<?php

namespace App\Events\JobCategories;

/** Synchronous listeners share the merge transaction, before retiring the duplicate. */
final readonly class ProfessionConsolidating
{
    public function __construct(public string $old, public string $new) {}

    /** @param list<string> $codes
     * @return list<string>
     */
    public function remap(array $codes): array
    {
        return array_values(array_unique(array_map(fn (string $code): string => $code === $this->old ? $this->new : $code, $codes)));
    }
}
