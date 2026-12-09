<?php

namespace App\Http\Requests;

use SanderMuller\FluentValidation\FluentRule;
use App\Support\Cabinets\NativeReferences;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

class UpdateJobRequest extends FormRequest
{
    use HasFluentRules;

    /**
     * Only employers may edit jobs; ownership of the job is checked by the controller so a
     * missing job is a 404 rather than a 403.
     */
    public function authorize(): bool
    {
        return $this->user()?->isEmployer() ?? false;
    }

    /**
     * Every field is optional; `skills`, when present, replaces the job's skills.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...JobMatchingRules::rules(),
            'company_id' => \App\Validation\Fields::id()->nullable(),
            'country' => FluentRule::string()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->nullable()
                ->max(100),
            'currency' => FluentRule::string()
                ->nullable()
                ->rule('size:3'),
            'expires_at' => FluentRule::date()
                ->nullable()
                ->after('now'),
            'title' => FluentRule::string()
                ->sometimes()
                ->required()
                ->max(255),
            'description' => FluentRule::string()
                ->sometimes()
                ->required(),
            'location' => FluentRule::string()
                ->sometimes()
                ->required()
                ->max(255),
            'salary_range' => FluentRule::string()
                ->sometimes()
                ->nullable()
                ->max(255),
            'category_id' => FluentRule::integer()
                ->sometimes()
                ->required()
                ->rule(NativeReferences::exists('categories', 'categories')),
            'job_type_id' => FluentRule::integer()
                ->sometimes()
                ->required()
                ->rule(NativeReferences::exists('job_types', 'employment_types')),
            'status' => FluentRule::field()
                ->sometimes()
                ->required()
                ->rule('in:active,closed'),
            'skills' => FluentRule::array()
                ->sometimes()
                ->nullable(),
            'skills.*' => FluentRule::integer()
                ->distinct()
                ->rule(NativeReferences::exists('skills', 'skills')),
        ];
    }
}
