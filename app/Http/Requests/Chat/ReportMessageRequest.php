<?php

namespace App\Http\Requests\Chat;

use App\Support\Cabinets\ReportReason;
use App\Validation\Fields;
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
