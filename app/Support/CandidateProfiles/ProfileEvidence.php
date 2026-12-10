<?php

namespace App\Support\CandidateProfiles;

final class ProfileEvidence
{
    public const GROUPS = [
        'related_certifications' => ['certificate_id', 'certificate'],
        'related_portfolio_items' => ['portfolio_id', 'portfolio'],
    ];

    /** @return list<int> */
    public static function ids(array $data, string $group, string $legacy): array
    {
        $ids = array_key_exists($group, $data) ? $data[$group] : ($data[$legacy] ?? []);

        return array_values(array_map(intval(...), (array) $ids));
    }

    public static function links(string $type, array $data): array
    {
        $links = [];
        if ($type === 'language' && isset($data['certificate_id'])) {
            $links['certificate_id'] = [(int) $data['certificate_id'], 'certificate'];
        } elseif ($type === 'skill') {
            foreach (self::GROUPS as $field => [$legacy, $target]) {
                foreach (self::ids($data, $field, $legacy) as $index => $id) {
                    $links[$field.'.'.$index] = [$id, $target];
                }
            }
        }

        return $links;
    }
}
