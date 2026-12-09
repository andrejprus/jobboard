<?php

namespace App\Http\Requests\Messaging;

use App\Enums\Moderation\ReportReason;
use App\Rules\Fields;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class ReportMessageRequest extends ConversationRequest
{
    public function rules(): array
    {
        return [
            'message_id' => Fields::id()->required(),
            'reason' => FluentRule::field()->required()->rule(Rule::enum(ReportReason::class)),
            'details' => Fields::text(2000)->nullable(),
        ];
    }
}
