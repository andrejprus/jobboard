<?php

namespace App\Http\Requests\Jobs;

use App\Data\Jobs\JobCreationData;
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

class StoreJobRequest extends FormRequest
{
    use HasFluentRules;
    use ResolvesJobOccupation;

    /**
     * Only employers may post jobs (also enforced by the `role:employer` route middleware).
     */
    public function authorize(): bool
    {
        return $this->user()?->isEmployer() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * `company_name` renames (or creates) the employer's company and `skills` is synced to the
     * pivot table; neither is a job_listings column.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...JobMatchingRules::rules(),
            ...$this->occupationRules(),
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
                ->required()
                ->max(255),
            'company_id' => FluentRule::integer()
                ->sometimes()
                ->min(1),
            'company_name' => FluentRule::string()
                ->required()
                ->max(255),
            'description' => Fields::text(JobFormValidation::DESCRIPTION_MAX_LENGTH)->required(),
            'location' => FluentRule::string()
                ->required()
                ->max(255),
            'salary_range' => FluentRule::string()
                ->nullable()
                ->max(255),
            'category_id' => FluentRule::integer()
                ->required()
                ->rule(NativeReferences::exists(Category::class)),
            'job_type_id' => FluentRule::integer()
                ->required()
                ->rule(NativeReferences::exists(JobType::class)),
            'skills' => FluentRule::array()->nullable(),
            'skills.*' => FluentRule::integer()->distinct(),
        ];
    }

    public function after(): array
    {
        return [LegacyJobSkills::check(...)];
    }

    public function jobData(): JobCreationData
    {
        return new JobCreationData(
            $this->validated('company_name'),
            $this->safe()->except([...$this->occupationKeys(), 'company_name', 'company_id', 'skills']),
            $this->validated('skills'),
            $this->safe()->only($this->occupationKeys()),
        );
    }
}
