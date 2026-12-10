<?php

namespace App\Rules\Candidates;

use App\Filters\Candidates\CandidateBooleanQuery;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final class ValidCandidateSearchExpression implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (($this->data['search_mode'] ?? null) !== 'boolean' || ! is_string($value) || trim($value) === '') {
            return;
        }

        try {
            CandidateBooleanQuery::parse($value);
        } catch (InvalidArgumentException $exception) {
            $fail('candidate_search.'.$exception->getMessage())->translate();
        }
    }
}
