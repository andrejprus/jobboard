<?php

namespace App\Http\Requests\Jobs;

use App\Data\Jobs\JobUpdateData;
use App\Enums\Jobs\JobStatus;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\Jobs\JobFormValidation;
use App\Rules\Jobs\LegacyJobSkills;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class UpdateJobRequest extends FormRequest
{
    use HasFluentRules;
    use ResolvesJobOccupation;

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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...JobMatchingRules::rules(),
            ...$this->occupationRules(),
            'company_id' => Fields::id()->nullable(),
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
            'description' => Fields::text(JobFormValidation::DESCRIPTION_MAX_LENGTH)->sometimes()->required(),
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
                ->rule(NativeReferences::exists(Category::class)),
            'job_type_id' => FluentRule::integer()
                ->sometimes()
                ->required()
                ->rule(NativeReferences::exists(JobType::class)),
            'status' => FluentRule::enum(JobStatus::class)
                ->sometimes()
                ->required(),
            'skills' => FluentRule::array()->nullable(),
            'skills.*' => FluentRule::integer()->distinct(),
        ];
    }

    public function after(): array
    {
        return [LegacyJobSkills::check(...)];
    }

    public function jobData(): JobUpdateData
    {
        $validated = $this->validated();

        return new JobUpdateData(
            $this->safe()->except([...$this->occupationKeys(), 'status', 'skills', 'company_id']),
            isset($validated['status']) ? JobStatus::from($validated['status']) : null,
            array_key_exists('skills', $validated) ? ($validated['skills'] ?? []) : null,
            $this->safe()->only($this->occupationKeys()),
        );
    }
}
