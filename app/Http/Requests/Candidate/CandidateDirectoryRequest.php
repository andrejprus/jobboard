<?php

namespace App\Http\Requests\Candidate;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class CandidateDirectoryRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'company_id' => FluentRule::integer()->sometimes()->min(1),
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
                ->rule('alpha:ascii')
                ->rule('size:3'),
        ];
    }
}
