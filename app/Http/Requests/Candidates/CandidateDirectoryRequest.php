<?php

namespace App\Http\Requests\Candidates;

use App\Filters\Geography\LocationFilters;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Rules\ValidCurrencyCode;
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
            ...LocationFilters::rules(),
            'skills' => FluentRule::list()->nullable()->max(50)->each(FluentRule::integer()->min(1)),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255),
            'profession' => FluentRule::string()
                ->nullable()
                ->max(100),
            'country' => FluentRule::string()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->nullable()
                ->max(100),
            'qualification' => FluentRule::string()
                ->nullable()
                ->max(100),
            'experience' => FluentRule::numeric()
                ->nullable()
                ->min(0)
                ->max(100),
            'relocate' => FluentRule::boolean()
                ->nullable(),
            'language' => FluentRule::string()
                ->nullable()
                ->max(100),
            'education' => FluentRule::string()
                ->nullable()
                ->max(150),
            'certificate' => FluentRule::string()
                ->nullable()
                ->max(150),
            'work_format' => FluentRule::string()
                ->nullable()
                ->max(150),
            'available_by' => FluentRule::field()
                ->nullable()
                ->rule('date_format:Y-m-d'),
            'salary_max' => FluentRule::numeric()
                ->nullable()
                ->min(0)
                ->max(1000000000),
            'currency' => FluentRule::field()
                ->requiredWith('salary_max')
                ->nullable()
                ->rule(new ValidCurrencyCode(allowLowercase: true)),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                try {
                    $this->location = LocationFilters::resolve($validator->validated());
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
