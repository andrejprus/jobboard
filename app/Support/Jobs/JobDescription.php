<?php

namespace App\Support\Jobs;

use Illuminate\Validation\ValidationException;

final class JobDescription
{
    private const CHILDREN = [
        'doc' => ['paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList'],
        'blockquote' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote'],
        'bulletList' => ['listItem'],
        'orderedList' => ['listItem'],
        'listItem' => ['paragraph', 'blockquote', 'bulletList', 'orderedList'],
        'paragraph' => ['text', 'hardBreak'],
        'heading' => ['text', 'hardBreak'],
        'text' => [],
        'hardBreak' => [],
    ];

    public static function document(mixed $value): array
    {
        if (! is_array($value) || ($value['type'] ?? null) !== 'doc') {
            self::invalid();
        }
        $remaining = 2500;

        return self::walk($value, 0, $remaining);
    }

    public static function fromPlainText(string $value): array
    {
        $parts = preg_split('/\R/u', $value) ?: [];
        $content = array_map(fn (string $line) => $line === ''
            ? ['type' => 'paragraph']
            : ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $line]]], $parts);

        return ['type' => 'doc', 'content' => $content ?: [['type' => 'paragraph']]];
    }

    public static function plain(array $node): string
    {
        return match ($node['type']) {
            'text' => $node['text'],
            'hardBreak' => "\n",
            'paragraph', 'heading' => implode('', array_map(self::plain(...), $node['content'] ?? [])),
            default => implode("\n", array_map(self::plain(...), $node['content'] ?? [])),
        };
    }

    public static function safeUrl(mixed $text): bool
    {
        if (! is_string($text) || preg_match('/[\x00-\x20\x7f]/', $text) || ! filter_var($text, FILTER_VALIDATE_URL)) {
            return false;
        }
        $url = parse_url($text);

        return in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
            && ! empty($url['host']) && ! isset($url['user'], $url['pass']) && ! isset($url['user']);
    }

    private static function walk(array $source, int $depth, int &$remaining): array
    {
        $type = $source['type'] ?? '';
        if (! is_string($type) || ! array_key_exists($type, self::CHILDREN) || $depth > 12 || $remaining-- <= 0) {
            self::invalid();
        }
        $node = ['type' => $type];

        if ($type === 'text') {
            $text = $source['text'] ?? null;
            if (! is_string($text) || $text === '' || mb_strlen($text) > 30000) {
                self::invalid();
            }
            $node['text'] = $text;
            if (isset($source['marks'])) {
                $node['marks'] = self::marks($source['marks']);
            }

            return $node;
        }

        if ($type === 'heading') {
            $level = $source['attrs']['level'] ?? 2;
            if (! in_array($level, [2, 3], true)) {
                self::invalid();
            }
            $node['attrs'] = ['level' => $level];
        }
        if ($type === 'orderedList') {
            $start = $source['attrs']['start'] ?? 1;
            if (! is_int($start) || $start < 1 || $start > 1000) {
                self::invalid();
            }
            $node['attrs'] = ['start' => $start];
        }

        $children = $source['content'] ?? [];
        if (! is_array($children) || ! array_is_list($children)) {
            self::invalid();
        }
        foreach ($children as $child) {
            if (! is_array($child) || ! in_array($child['type'] ?? null, self::CHILDREN[$type], true)) {
                self::invalid();
            }
            $node['content'][] = self::walk($child, $depth + 1, $remaining);
        }
        if ($type === 'doc' && $children === []) {
            $node['content'] = [['type' => 'paragraph']];
        }

        return $node;
    }

    private static function marks(mixed $marks): array
    {
        if (! is_array($marks) || ! array_is_list($marks) || count($marks) > 3) {
            self::invalid();
        }
        $seen = [];
        $safe = [];
        foreach ($marks as $mark) {
            $type = $mark['type'] ?? null;
            if (! in_array($type, ['bold', 'italic', 'link'], true) || in_array($type, $seen, true)) {
                self::invalid();
            }
            $seen[] = $type;
            if ($type === 'link') {
                $url = $mark['attrs']['href'] ?? null;
                if (! self::safeUrl($url) || strlen($url) > 2048) {
                    self::invalid();
                }
                $safe[] = ['type' => $type, 'attrs' => ['href' => $url]];
            } else {
                $safe[] = ['type' => $type];
            }
        }

        return $safe;
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['form.description' => 'Use supported text formatting and safe web links in the description.']);
    }
}
