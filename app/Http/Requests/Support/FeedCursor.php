<?php

namespace App\Http\Requests\Support;

use App\Rules\Fields;
use Closure;
use Illuminate\Pagination\Cursor;
use SanderMuller\FluentValidation\Rules\StringRule;

final class FeedCursor
{
    /** @param array<string, Closure(mixed): bool> $fields */
    public static function rule(array $fields): StringRule
    {
        return Fields::text(256)->bail()->nullable()->regex('/^[A-Za-z0-9_-]+$/D')
            ->rule(static function (string $attribute, mixed $value, Closure $fail) use ($fields): void {
                $cursor = Cursor::fromEncoded($value);
                $data = $cursor?->toArray() ?? [];
                $direction = $data['_pointsToNextItems'] ?? null;
                unset($data['_pointsToNextItems']);

                if (! is_bool($direction) || array_diff_key($fields, $data) !== [] || array_diff_key($data, $fields) !== []) {
                    $fail('validation.regex')->translate();

                    return;
                }

                foreach ($fields as $key => $check) {
                    if (! $check($data[$key])) {
                        $fail('validation.regex')->translate();

                        return;
                    }
                }
            });
    }

    public static function positiveId(mixed $value): bool
    {
        return is_int($value) && $value > 0;
    }

    public static function timestamp(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?$/D', $value, $date) === 1
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
    }
}
