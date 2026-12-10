<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyPageRequest;
use App\Rules\Candidates\CandidateSearchFilters;
use App\Rules\Fields;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

final class CandidateDirectoryRequest extends CompanyPageRequest
{
    private array $location;

    protected function prepareForValidation(): void
    {
        $skills = $this->input('skills');
        if (is_string($skills)) {
            $skills = $skills === '' ? [] : explode(',', $skills, 51);
        }
        if ($this->routeIs('audience.employer.candidate-search')) {
            $this->merge(['skills' => $skills]);

            return;
        }

        // The unversioned endpoint has historically accepted mixed lists of skill IDs.
        if (is_array($skills) && count($skills) <= 50) {
            $skills = array_values(array_filter(array_map(static function (mixed $value): ?int {
                if (! is_int($value) && (! is_string($value) || ! preg_match('/^\s*\d+\s*$/D', $value))) {
                    return null;
                }

                return (int) $value > 0 ? (int) $value : null;
            }, $skills)));
        }
        $this->merge(['skills' => is_array($skills) ? $skills : null]);
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...CandidateSearchFilters::rules(),
            'compare_ids' => FluentRule::list()->sometimes()->min(2)->max(4)->each(Fields::id()->required()->distinct()),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                try {
                    $this->location = CandidateSearchFilters::resolve($validator->validated());
                } catch (ValidationException $exception) {
                    $validator->errors()->merge($exception->errors());
                }
            }
        }];
    }

    public function location(): array
    {
        return $this->location;
    }
}
