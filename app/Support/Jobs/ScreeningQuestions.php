<?php

namespace App\Support\Jobs;

use App\Enums\Jobs\ScreeningQuestionType;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ScreeningQuestions
{
    public const MAX_QUESTIONS = 10;

    public const MAX_CHOICES = 30;

    public const MAX_ANSWER_LENGTH = 2_000;

    public const MAX_ABSOLUTE_NUMBER = 1_000_000_000;

    public static function publicPayload(array $definitions, bool $preserveLegacyStrings): array
    {
        $questions = [];
        foreach ($definitions as $index => $question) {
            if (is_string($question)) {
                $questions[] = $preserveLegacyStrings ? $question : self::legacyQuestion($question, $index);
            } elseif (is_array($question) && is_string($question['label'] ?? null) && is_string($question['type'] ?? null)
                && ScreeningQuestionType::tryFrom($question['type']) !== null) {
                $questions[] = self::projectStructuredQuestion($question, $index);
            }
        }

        return $questions;
    }

    public static function publicDefinition(array $definitions): array
    {
        $questions = [];
        foreach ($definitions as $index => $question) {
            if (is_string($question)) {
                $questions[] = self::legacyQuestion($question, $index);
            } elseif (is_array($question)) {
                $questions[] = self::structuredQuestion($question, $index);
            }
        }

        return $questions;
    }

    private static function legacyQuestion(string $label, int|string $index): array
    {
        return [
            'id' => $index, 'label' => $label, 'type' => ScreeningQuestionType::Textarea->value,
            'required' => false, 'max_length' => self::MAX_ANSWER_LENGTH,
        ];
    }

    private static function structuredQuestion(array $question, int|string $index): array
    {
        $type = is_string($question['type'] ?? null) ? ScreeningQuestionType::tryFrom($question['type']) : null;

        return [
            'id' => $question['id'] ?? $index,
            'label' => $question['label'],
            'type' => $question['type'],
            'required' => (bool) ($question['required'] ?? false),
            ...Arr::only($question, match ($type) {
                ScreeningQuestionType::Number => ['min', 'max'],
                ScreeningQuestionType::Single, ScreeningQuestionType::Multiple => ['choices'],
                ScreeningQuestionType::Text, ScreeningQuestionType::Textarea => ['max_length'],
                default => [],
            }),
        ];
    }

    private static function projectStructuredQuestion(array $question, int|string $index): array
    {
        $fields = self::structuredQuestion($question, $index);
        if (! is_int($fields['id']) && ! is_string($fields['id'])) {
            $fields['id'] = $index;
        }
        foreach (['min', 'max', 'max_length'] as $limit) {
            if (isset($fields[$limit]) && ! is_numeric($fields[$limit])) {
                unset($fields[$limit]);
            }
        }
        if (isset($fields['max_length'])) {
            $fields['max_length'] = (int) $fields['max_length'];
        }
        if (array_key_exists('choices', $fields)) {
            $choices = is_array($fields['choices']) ? array_filter($fields['choices'], 'is_string') : [];
            $fields['choices'] = array_slice(array_values($choices), 0, self::MAX_CHOICES);
        }

        return $fields;
    }

    public static function validateAnswers(array $definitions, array $answers): array
    {
        $definitions = self::publicDefinition($definitions);
        if (array_diff(array_keys($answers), array_column($definitions, 'id')) !== []) {
            throw ValidationException::withMessages(['screening_answers' => __('jobboard_validation.screening_changed')]);
        }

        $snapshot = [];
        $errors = [];
        foreach ($definitions as $definition) {
            $id = $definition['id'];
            $answer = $answers[$id] ?? null;
            if ($answer === null || (is_string($answer) && trim($answer) === '') || $answer === []) {
                $answer = null;
                if ($definition['required']) {
                    $errors['screening_answers.'.$id] = __('jobboard_validation.screening_required');
                }
            } else {
                $answer = self::normalizeAnswer($definition, $answer);
                if ($answer === null) {
                    $errors['screening_answers.'.$id] = __('jobboard_validation.screening_invalid');
                }
            }
            $snapshot[] = ['id' => $id, 'question' => $definition['label'], 'answer' => $answer];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $snapshot;
    }

    private static function normalizeAnswer(array $definition, mixed $answer): mixed
    {
        $type = is_string($definition['type']) ? ScreeningQuestionType::tryFrom($definition['type']) : null;

        return match ($type) {
            ScreeningQuestionType::Text, ScreeningQuestionType::Textarea => is_string($answer)
                && mb_strlen(trim($answer)) <= ($definition['max_length'] ?? self::MAX_ANSWER_LENGTH)
                && ($type !== ScreeningQuestionType::Text || ! preg_match('/[\r\n]/', $answer)) ? trim($answer) : null,
            ScreeningQuestionType::Boolean => match ($answer) {
                true, 'true', '1', 1 => true,
                false, 'false', '0', 0 => false,
                default => null,
            },
            ScreeningQuestionType::Number => self::number($definition, $answer),
            ScreeningQuestionType::Single => is_string($answer) && in_array($answer, $definition['choices'] ?? [], true) ? $answer : null,
            ScreeningQuestionType::Multiple => self::choices($definition, $answer),
            default => null,
        };
    }

    private static function number(array $definition, mixed $answer): ?float
    {
        if ((! is_string($answer) && ! is_int($answer) && ! is_float($answer)) || ! is_numeric($answer)) {
            return null;
        }
        $number = (float) $answer;

        return is_finite($number) && $number >= ($definition['min'] ?? -self::MAX_ABSOLUTE_NUMBER)
            && $number <= ($definition['max'] ?? self::MAX_ABSOLUTE_NUMBER) ? $number : null;
    }

    private static function choices(array $definition, mixed $answer): ?array
    {
        if (! is_array($answer) || ! array_is_list($answer) || count($answer) > self::MAX_CHOICES) {
            return null;
        }
        $choices = $definition['choices'] ?? [];
        $selected = [];
        foreach ($answer as $value) {
            if (! is_string($value) || ! in_array($value, $choices, true) || in_array($value, $selected, true)) {
                return null;
            }
            $selected[] = $value;
        }

        return $selected;
    }
}
