<?php

namespace App\Http\Requests\Chat;

use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StartConversationRequest extends FormRequest
{
    use HasFluentRules;

    public function messages(): array
    {
        return [
            'seeker_id.exists' => __('jobboard_validation.seeker_missing'),
            'job_listing_id.exists' => __('jobboard_validation.job_company_missing'),
        ];
    }

    public function rules(): array
    {
        return [
            'seeker_id' => FluentRule::integer()->required()->exists('users', 'id', fn (Exists $rule) => $rule->where('role', 'seeker')->where('is_admin', false)->whereNull('blocked_at')),
            'job_listing_id' => FluentRule::integer()->nullable()->exists('job_listings', 'id'),
            'company_id' => Fields::id()->nullable(),
            'message' => Fields::text(10000)->required(),
        ];
    }
}
