<?php

namespace App\Support;

use App\Enums\Jobs\SalaryPeriod;

final class SalaryAmounts
{
    private const PROFILE_FIELDS = [
        'expected_salary_min' => 'minimum_salary',
        'expected_salary_max' => 'desired_salary',
        'expected_salary_currency' => 'currency',
    ];

    /** @return array{salary_min_minor: int|null, salary_max_minor: int|null} */
    public static function jobForm(array $form): array
    {
        $salary = (array) ($form['salary'] ?? []);
        $currency = $salary['currency'] ?? null;

        return [
            'salary_min_minor' => MinorUnits::of($salary['min'] ?? null, $currency),
            'salary_max_minor' => MinorUnits::of($salary['max'] ?? null, $currency),
        ];
    }

    /**
     * Human-readable compatibility field for callers of the legacy vacancy API.
     * The structured API continues to return decimals and machine values.
     */
    public static function jobLabel(array $salary, ?string $locale = null): ?string
    {
        if (! isset($salary['currency'], $salary['period']) || (! isset($salary['min']) && ! isset($salary['max']))) {
            return null;
        }

        $amount = match (true) {
            isset($salary['min'], $salary['max']) => $salary['min'].'–'.$salary['max'],
            isset($salary['min']) => __('runtime.jobs.salary_from', ['amount' => $salary['min']], $locale),
            default => __('runtime.jobs.salary_up_to', ['amount' => $salary['max']], $locale),
        };

        $period = SalaryPeriod::tryFrom($salary['period']);
        $periodLabel = $period === null ? $salary['period'] : __('runtime.jobs.period.'.$period->value, locale: $locale);

        return $amount.' '.$salary['currency'].' / '.$periodLabel;
    }

    /** @return array{expected_salary_min_minor: int|null, expected_salary_max_minor: int|null} */
    public static function profile(array $profile): array
    {
        $currency = self::profileValue($profile, 'expected_salary_currency');

        return [
            'expected_salary_min_minor' => MinorUnits::of(self::profileValue($profile, 'expected_salary_min'), $currency),
            'expected_salary_max_minor' => MinorUnits::of(self::profileValue($profile, 'expected_salary_max'), $currency),
        ];
    }

    private static function profileValue(array $profile, string $key): mixed
    {
        $current = (array) ($profile['job_preferences'] ?? []);

        return array_key_exists($key, $current) ? $current[$key] : ($profile['preferences'][self::PROFILE_FIELDS[$key]] ?? null);
    }

    public static function matching(array $requirements): ?int
    {
        return MinorUnits::of($requirements['maximum_salary'] ?? null, $requirements['salary_currency'] ?? null);
    }
}
