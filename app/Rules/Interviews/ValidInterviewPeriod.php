<?php

namespace App\Rules\Interviews;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

final class ValidInterviewPeriod implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $start = $this->data['starts_at'] ?? null;
        if ((! is_string($start) && ! is_numeric($start)) || (! is_string($value) && ! is_numeric($value))) {
            return;
        }

        try {
            $start = CarbonImmutable::parse((string) $start);
            $end = CarbonImmutable::parse((string) $value);
        } catch (InvalidFormatException) {
            return;
        }

        if (! self::precedes($start, $end)) {
            $fail('recruitment_validation.interview.invalid_period')->translate();
        }
    }

    public static function assertSchedule(DateTimeInterface $start, DateTimeInterface $end): void
    {
        if (! self::precedes(now(), $start)) {
            throw ValidationException::withMessages(['starts_at' => __('recruitment_validation.interview.future_start')]);
        }

        if (! self::precedes($start, $end)) {
            throw ValidationException::withMessages(['ends_at' => __('recruitment_validation.interview.invalid_period')]);
        }
    }

    private static function precedes(DateTimeInterface $first, DateTimeInterface $second): bool
    {
        // The persisted schedule has second precision.
        return $first->getTimestamp() < $second->getTimestamp();
    }
}
