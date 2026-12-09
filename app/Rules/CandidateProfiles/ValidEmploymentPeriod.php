<?php

namespace App\Rules\CandidateProfiles;

use Illuminate\Validation\ValidationException;

final class ValidEmploymentPeriod
{
    /**
     * Check a profile period after incoming fields have been combined with persisted values.
     */
    public static function normalize(string $type, array $data): array
    {
        $fields = match ($type) {
            'work' => ['starts_at', 'ends_at', 'current'],
            'education' => ['starts_at', 'ends_at', 'ongoing'],
            'certificate' => ['issued_at', 'expires_at', 'does_not_expire'],
            default => null,
        };
        if ($fields === null) {
            return $data;
        }

        [$start, $end, $ongoing] = $fields;
        if ($data[$ongoing] ?? false) {
            $data[$end] = null;
        } elseif (! empty($data[$end]) && (empty($data[$start]) || $data[$end] < $data[$start])) {
            throw ValidationException::withMessages([$end => __('career_validation.date_order')]);
        }

        return $data;
    }
}
