<?php

namespace App\Http\Requests\Chat;

use App\Models\Conversation;
use App\Support\Chat\ChatAccess;
use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

class ConversationRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');
        if (! $conversation instanceof Conversation) {
            return false;
        }

        $validated = RuleSet::from($this->companyRules())->validate($this->only('company_id'));
        ChatAccess::require($this, $conversation, isset($validated['company_id']) ? (int) $validated['company_id'] : null);

        return true;
    }

    private function companyRules(): array
    {
        return ['company_id' => Fields::id()->nullable()];
    }
}
