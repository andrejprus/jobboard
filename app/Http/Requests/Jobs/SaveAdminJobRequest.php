<?php

namespace App\Http\Requests\Jobs;

use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Queries\JobCategories\NativeReferences;
use App\Rules\Fields;
use App\Rules\Jobs\JobFormValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveAdminJobRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        $keys = $this->isMethod('post') ? $this->headers->all('Idempotency-Key') : [];
        $this->merge(['request_uuid' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        return [
            'company_id' => $this->isMethod('post')
                ? Fields::id()->required()->rule(Rule::exists(Company::class, 'id'))
                : FluentRule::field()->rule('missing'),
            'title' => Fields::text(255)->required(),
            'description' => Fields::text(JobFormValidation::DESCRIPTION_MAX_LENGTH)->required(),
            'location' => Fields::text(255)->required(),
            'salary_range' => Fields::text(255)->nullable(),
            'category_id' => Fields::id()->required()->rule(NativeReferences::exists(Category::class)),
            'job_type_id' => Fields::id()->required()->rule(NativeReferences::exists(JobType::class)),
            'status' => FluentRule::field()->rule('missing'),
            'moderation_status' => FluentRule::field()->rule('missing'),
            'is_draft' => FluentRule::field()->rule('missing'),
            'request_uuid' => FluentRule::uuid()->nullable(),
        ];
    }
}
