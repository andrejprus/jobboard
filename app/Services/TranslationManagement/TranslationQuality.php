<?php

namespace App\Services\TranslationManagement;

use App\Data\TranslationManagement\TranslationKey;
use Illuminate\Validation\ValidationException;

final class TranslationQuality
{
    public const MAX_TEXT_LENGTH = 10_000;

    private const MAX_LABEL_LENGTH = 200;

    public const MAX_COMMENT_LENGTH = 2_000;

    public const MAX_IMPORT_ENTRIES = 200;

    public function validate(TranslationKey $definition, string $text): void
    {
        $issues = $this->issues($definition, $text);
        if ($issues !== []) {
            throw ValidationException::withMessages(['text' => $issues]);
        }
    }

    /** @return list<string> */
    public function issues(TranslationKey $definition, string $text): array
    {
        if (trim($text) === '') {
            return [__('translations.errors.text_required')];
        }

        $limit = $this->limit($definition);
        if (mb_strlen($text) > $limit) {
            return [__('validation.max.string', ['attribute' => __('translations.fields.text'), 'max' => $limit])];
        }

        if ($this->unsafe($text)) {
            return [__('translations.errors.unsafe_content')];
        }
        if ($definition->dictionaryField !== null) {
            return [];
        }

        $issues = [];
        $source = $definition->sourceText;
        if ($this->parameters($source) !== $this->parameters($text)
            || ($definition->usesVueFormat && $this->hasUnparsedBraces($text))) {
            $issues[] = __('translations.errors.placeholders');
        }
        if (! $this->preservesPluralBranches($source, $text)) {
            $issues[] = __('translations.errors.plural_branches');
        }

        return $issues;
    }

    private function limit(TranslationKey $definition): int
    {
        if ($definition->dictionaryField !== null) {
            return $definition->dictionaryField->textLimit();
        }

        $label = in_array($definition->group, ['actions', 'navigation'], true)
            || ($definition->group === 'enums' && str_ends_with($definition->key, '.label'));

        return $label
            ? (int) config('translation-management.max_label_length', self::MAX_LABEL_LENGTH)
            : self::MAX_TEXT_LENGTH;
    }

    private function hasUnparsedBraces(string $text): bool
    {
        // The Vue runtime interpolates only named tokens and evaluates plural branches.
        return preg_match('/[{}]/', preg_replace('/\{[a-zA-Z0-9_-]+\}/', '', $text)) !== 0;
    }

    public function unsafe(string $text): bool
    {
        // Inspect encoded markup as well as the literal form while retaining the original plain text.
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/<\s*[!?\/a-z]|@(?:\.[a-z]+)?:|\b(?:javascript|vbscript|data)\s*:\s*\S|[\x00-\x08\x0B\x0C\x0E-\x1F]/iu', $decoded) !== 0;
    }

    /** @return list<string> */
    private function parameters(string $text): array
    {
        preg_match_all('/(?<![\w\/]):[a-z][a-z0-9_]*|\{[a-z0-9_-]+\}/iu', $text, $matches);
        $parameters = array_values(array_unique($matches[0]));
        sort($parameters, SORT_STRING);

        return $parameters;
    }

    private function preservesPluralBranches(string $source, string $text): bool
    {
        $vuePlural = str_contains($source, ' | ') && str_contains($source, '{count}');
        $laravelPlural = str_contains($source, '|') && (str_contains($source, ':count') || preg_match('/(?:^|\|)\s*(?:\{\d+\}|\[\d+,)/', $source));
        if (! $vuePlural && ! $laravelPlural) {
            if (! str_contains($source, '|')) {
                return ! str_contains($text, ' | ');
            }

            return true;
        }

        $branches = array_map(trim(...), explode($vuePlural ? ' | ' : '|', $text));
        if (count($branches) < 2 || in_array('', $branches, true)) {
            return false;
        }

        if ($laravelPlural) {
            $selector = '/^\s*(?:\{\d+\}|\[(?:-?\d+|\*),(?:-?\d+|\*)\])/';
            $selectors = static function (string $message) use ($selector): array {
                return array_values(array_filter(array_map(static function (string $part) use ($selector): string {
                    preg_match($selector, $part, $match);

                    return trim($match[0] ?? '');
                }, explode('|', $message))));
            };

            return $selectors($source) === $selectors($text);
        }

        return true;
    }
}
