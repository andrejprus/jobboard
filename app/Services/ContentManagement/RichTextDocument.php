<?php

namespace App\Services\ContentManagement;

use App\Rules\SafeUrl;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RichTextDocument
{
    private const CHILDREN = [
        'doc' => ['paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList'],
        'blockquote' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote'],
        'bulletList' => ['listItem'],
        'orderedList' => ['listItem'],
        'listItem' => ['paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList'],
        'paragraph' => ['text', 'hardBreak'],
        'heading' => ['text', 'hardBreak'],
        'text' => [],
        'hardBreak' => [],
    ];

    public static function document(mixed $value, string $attribute, ?int $maxLength = null): array
    {
        if (! is_array($value) || ($value['type'] ?? null) !== 'doc') {
            self::invalid($attribute);
        }
        $remaining = 2500;

        $remainingText = 60000;
        $document = self::walk($value, 0, $remaining, $remainingText, $attribute);
        if ($maxLength !== null && mb_strlen(Str::trim(self::plain($document))) > $maxLength) {
            $name = Str::afterLast($attribute, '.');
            $field = Str::beforeLast($name, '_document');
            $attributes = __('validation.attributes');
            throw ValidationException::withMessages([$attribute => __('validation.max.string', [
                'attribute' => $attributes[$attribute] ?? $attributes[$name] ?? $attributes[$field] ?? str_replace('_', ' ', $field),
                'max' => $maxLength,
            ])]);
        }

        return $document;
    }

    public static function fromPlainText(string $value): array
    {
        $parts = preg_split('/\R/u', $value) ?: [];
        $content = array_map(fn (string $line) => $line === ''
            ? ['type' => 'paragraph']
            : ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $line]]], $parts);

        return ['type' => 'doc', 'content' => $content ?: [['type' => 'paragraph']]];
    }

    /** @param array<string, int> $limits */
    public static function withPlainFields(array $data, array $limits, string $prefix = ''): array
    {
        foreach ($limits as $field => $limit) {
            $documentKey = $field.'_document';
            if (isset($data[$documentKey])) {
                $document = self::document($data[$documentKey], $prefix.$documentKey, $limit);
                $text = Str::trim(self::plain($document));
                $data[$field] = $text === '' ? null : $text;
                $data[$documentKey] = $text === '' ? null : $document;
            } elseif (array_key_exists($field, $data)) {
                $data[$documentKey] = null;
            }
        }

        return $data;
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

    private static function walk(array $source, int $depth, int &$remaining, int &$remainingText, string $attribute): array
    {
        $type = $source['type'] ?? '';
        if (! is_string($type) || ! array_key_exists($type, self::CHILDREN) || $depth > 12 || $remaining-- <= 0) {
            self::invalid($attribute);
        }
        $node = ['type' => $type];

        if ($type === 'text') {
            $text = $source['text'] ?? null;
            if (! is_string($text) || $text === '' || mb_strlen($text) > 30000 || ($remainingText -= mb_strlen($text)) < 0) {
                self::invalid($attribute);
            }
            $node['text'] = $text;
            if (isset($source['marks'])) {
                $node['marks'] = self::marks($source['marks'], $attribute);
            }

            return $node;
        }

        if ($type === 'heading') {
            $level = $source['attrs']['level'] ?? 2;
            if (! in_array($level, [2, 3], true)) {
                self::invalid($attribute);
            }
            $node['attrs'] = ['level' => $level];
        }
        if ($type === 'orderedList') {
            $start = $source['attrs']['start'] ?? 1;
            if (! is_int($start) || $start < 1 || $start > 1000) {
                self::invalid($attribute);
            }
            $node['attrs'] = ['start' => $start];
        }

        $children = $source['content'] ?? [];
        if (! is_array($children) || ! array_is_list($children)) {
            self::invalid($attribute);
        }
        if (in_array($type, ['blockquote', 'bulletList', 'orderedList', 'listItem'], true) && $children === []) {
            self::invalid($attribute);
        }
        if ($type === 'listItem' && ($children[0]['type'] ?? null) !== 'paragraph') {
            self::invalid($attribute);
        }
        foreach ($children as $child) {
            if (! is_array($child) || ! in_array($child['type'] ?? null, self::CHILDREN[$type], true)) {
                self::invalid($attribute);
            }
            $node['content'][] = self::walk($child, $depth + 1, $remaining, $remainingText, $attribute);
        }
        if ($type === 'doc' && $children === []) {
            $node['content'] = [['type' => 'paragraph']];
        }

        return $node;
    }

    private static function marks(mixed $marks, string $attribute): array
    {
        if (! is_array($marks) || ! array_is_list($marks) || count($marks) > 3) {
            self::invalid($attribute);
        }
        $seen = [];
        $safe = [];
        foreach ($marks as $mark) {
            if (! is_array($mark)) {
                self::invalid($attribute);
            }
            $type = $mark['type'] ?? null;
            if (! in_array($type, ['bold', 'italic', 'link'], true) || in_array($type, $seen, true)) {
                self::invalid($attribute);
            }
            $seen[] = $type;
            if ($type === 'link') {
                $url = $mark['attrs']['href'] ?? null;
                if (! SafeUrl::allows($url) || strlen($url) > 2048) {
                    self::invalid($attribute);
                }
                $safe[] = ['type' => $type, 'attrs' => ['href' => $url]];
            } else {
                $safe[] = ['type' => $type];
            }
        }

        return $safe;
    }

    public static function articleHtml(?array $document, ?string $text): string
    {
        return $document === null
            ? trim(view('components.public.paragraph', ['text' => $text])->render())
            : self::html($document);
    }

    public static function html(array $document): string
    {
        return self::htmlNode(self::document($document, 'content'));
    }

    private static function htmlNode(array $node): string
    {
        if ($node['type'] === 'text') {
            $html = e($node['text']);
            foreach (array_reverse($node['marks'] ?? []) as $mark) {
                $html = match ($mark['type']) {
                    'bold' => '<strong>'.$html.'</strong>',
                    'italic' => '<em>'.$html.'</em>',
                    'link' => '<a href="'.e($mark['attrs']['href']).'" target="_blank" rel="noopener noreferrer">'.$html.'</a>',
                    default => self::invalid('description_document'),
                };
            }

            return $html;
        }
        if ($node['type'] === 'hardBreak') {
            return '<br>';
        }

        $content = implode('', array_map(self::htmlNode(...), $node['content'] ?? []));
        if ($node['type'] === 'doc') {
            return $content;
        }
        $tag = match ($node['type']) {
            'paragraph' => 'p',
            'heading' => 'h'.$node['attrs']['level'],
            'blockquote' => 'blockquote',
            'bulletList' => 'ul',
            'orderedList' => 'ol',
            'listItem' => 'li',
            default => self::invalid('description_document'),
        };
        $attributes = $tag === 'ol' && $node['attrs']['start'] !== 1 ? ' start="'.$node['attrs']['start'].'"' : '';

        return '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
    }

    private static function invalid(string $attribute): never
    {
        throw ValidationException::withMessages([$attribute => __('jobboard_validation.description_format')]);
    }
}
