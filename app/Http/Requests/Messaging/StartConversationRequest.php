<?php

namespace App\Http\Requests\Messaging;

use App\Data\Messaging\OutgoingMessage;
use App\Enums\Identity\UserRole;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Rules\Fields;
use App\Services\Messaging\ChatAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Exists;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

final class StartConversationRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        $selection = RuleSet::from($this->companyRules())->validate($this->only('company_id'));
        ChatAccess::selectedCompany($this->user(), isset($selection['company_id']) ? (int) $selection['company_id'] : null);

        return true;
    }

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
            'seeker_id' => FluentRule::integer()->required()->exists(User::class, 'id', fn (Exists $rule) => $rule->where('role', UserRole::Seeker->value)->where('is_admin', false)->whereNull('blocked_at')),
            'job_listing_id' => FluentRule::integer()->nullable()->exists(JobListing::class, 'id'),
            ...$this->companyRules(),
            'message' => Fields::text(10000)->required(),
            'client_nonce' => SendChatMessage::nonce(),
        ];
    }

    private function companyRules(): array
    {
        return ['company_id' => Fields::id()->nullable()];
    }

    public function outgoing(): OutgoingMessage
    {
        return new OutgoingMessage($this->validated('message'), nonce: $this->validated('client_nonce'));
    }
}
