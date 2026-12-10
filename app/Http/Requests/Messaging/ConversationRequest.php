<?php

namespace App\Http\Requests\Messaging;

use App\Http\Resources\Support\MessageResource;
use App\Models\Messaging\Conversation;
use App\Rules\Fields;
use App\Services\Messaging\ChatAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

class ConversationRequest extends FormRequest
{
    use HasFluentRules;

    private ?int $companyId = null;

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');
        if (! $conversation instanceof Conversation) {
            return false;
        }

        $validated = RuleSet::from($this->companyRules())->validate($this->only('company_id'));
        $conversation->loadMissing(ChatAccess::RELATIONS);
        $actor = $this->user();
        $company = ChatAccess::selectedCompany($actor, isset($validated['company_id']) ? (int) $validated['company_id'] : null);
        if (! ChatAccess::permits($actor, $conversation, $company)) {
            throw new HttpResponseException((new MessageResource(__('jobboard_messages.conversation_forbidden')))
                ->response($this)->setStatusCode(403));
        }

        $this->companyId = $company?->id;

        return true;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    private function companyRules(): array
    {
        return ['company_id' => Fields::id()->nullable()];
    }
}
