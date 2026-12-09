<?php

namespace App\Support\Jobs;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ScreeningQuestions
{
    public const TYPES = ['text', 'textarea', 'number', 'boolean', 'single', 'multiple'];

    public static function publicDefinition(array $definitions): array
    {
        $questions = [];
        foreach ($definitions as $index => $question) {
            if (is_string($question)) {
                $questions[] = ['id' => $index, 'label' => $question, 'type' => 'textarea', 'required' => false, 'max_length' => 2000];
            } elseif (is_array($question)) {
                $questions[] = [
                    'id' => $question['id'] ?? $index,
                    'label' => $question['label'],
                    'type' => $question['type'],
                    'required' => (bool) ($question['required'] ?? false),
                    ...Arr::only($question, match ($question['type']) {
                        'number' => ['min', 'max'],
                        'single', 'multiple' => ['choices'],
                        'text', 'textarea' => ['max_length'],
                        default => [],
                    }),
                ];
            }
        }

        return $questions;
    }

    public static function validateAnswers(array $definitions, array $answers): array
    {
        $definitions = self::publicDefinition($definitions);
        if (array_diff(array_keys($answers), array_column($definitions, 'id')) !== []) {
            throw ValidationException::withMessages(['screening_answers' => 'Some vacancy questions changed. Reload the vacancy before applying.']);
        }

        $snapshot = [];
        $errors = [];
        foreach ($definitions as $definition) {
            $id = $definition['id'];
            $answer = $answers[$id] ?? null;
            if ($answer === null || (is_string($answer) && trim($answer) === '') || $answer === []) {
                $answer = null;
                if ($definition['required']) {
                    $errors['screening_answers.'.$id] = 'Answer this required question.';
                }
            } else {
                $answer = self::normalizeAnswer($definition, $answer);
                if ($answer === null) {
                    $errors['screening_answers.'.$id] = 'Enter an answer in the indicated format and limits.';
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
        return match ($definition['type']) {
            'text', 'textarea' => is_string($answer) && mb_strlen(trim($answer)) <= ($definition['max_length'] ?? 2000)
                && ($definition['type'] !== 'text' || ! preg_match('/[\r\n]/', $answer)) ? trim($answer) : null,
            'boolean' => match ($answer) {
                true, 'true', '1', 1 => true,
                false, 'false', '0', 0 => false,
                default => null,
            },
            'number' => self::number($definition, $answer),
            'single' => is_string($answer) && in_array($answer, $definition['choices'] ?? [], true) ? $answer : null,
            'multiple' => self::choices($definition, $answer),
            default => null,
        };
    }

    private static function number(array $definition, mixed $answer): ?float
    {
        if ((! is_string($answer) && ! is_int($answer) && ! is_float($answer)) || ! is_numeric($answer)) {
            return null;
        }
        $number = (float) $answer;

        return is_finite($number) && $number >= ($definition['min'] ?? -1000000000)
            && $number <= ($definition['max'] ?? 1000000000) ? $number : null;
    }

    private static function choices(array $definition, mixed $answer): ?array
    {
        if (! is_array($answer) || ! array_is_list($answer) || count($answer) > 30) {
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
