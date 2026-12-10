<?php

namespace App\Support\CandidateProfiles;

use Illuminate\Validation\ValidationException;

final class WorkAchievements
{
    public const MAX_ITEMS = 50;

    public const MAX_ITEM_LENGTH = 500;

    public const MAX_LENGTH = 5000;

    /** @param list<string> $items */
    public static function document(array $items): ?array
    {
        if ($items === []) {
            return null;
        }

        if (mb_strlen(implode("\n", $items)) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([
                'achievement_items' => __('career_validation.achievement_length', ['max' => self::MAX_LENGTH]),
            ]);
        }

        return ['type' => 'doc', 'content' => [[
            'type' => 'bulletList',
            'content' => array_map(self::item(...), $items),
        ]]];
    }

    /** @return list<string>|null */
    public static function items(?array $document): ?array
    {
        $list = $document['content'][0] ?? null;
        if (($list['type'] ?? null) !== 'bulletList' || count($document['content']) !== 1) {
            return null;
        }

        $nodes = $list['content'] ?? [];
        if (! is_array($nodes) || $nodes === [] || count($nodes) > self::MAX_ITEMS) {
            return null;
        }

        $items = [];
        foreach ($nodes as $node) {
            $text = $node['content'][0]['content'][0]['text'] ?? null;
            if (! is_string($text) || trim($text) === '' || mb_strlen($text) > self::MAX_ITEM_LENGTH
                || preg_match('/\R/u', $text) !== 0 || self::item($text) !== $node) {
                return null;
            }
            $items[] = $text;
        }

        return $items;
    }

    private static function item(string $text): array
    {
        return ['type' => 'listItem', 'content' => [[
            'type' => 'paragraph',
            'content' => [['type' => 'text', 'text' => $text]],
        ]]];
    }
}
