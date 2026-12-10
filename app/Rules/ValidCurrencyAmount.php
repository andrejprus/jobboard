<?php

namespace App\Rules;

use App\Support\MinorUnits;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

final class ValidCurrencyAmount implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function __construct(private readonly string $currencyField) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $currency = Arr::get($this->data, $this->currencyField);
        $scale = $currency === null ? 4 : MinorUnits::scale($currency);
        if ($scale === null) {
            $fail('validation.regex')->translate();

            return;
        }
        $minor = MinorUnits::fromDecimal($value, $scale);
        if ($minor === null || $minor > 1_000_000_000 * (10 ** $scale)) {
            $fail('validation.regex')->translate();
        }
    }
}
