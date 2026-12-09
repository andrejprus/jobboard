<?php

namespace App\Actions\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class ReportConversationMessage
{
    public function run(User $actor, Conversation $conversation, int $messageId, string $reason, ?string $details): Report
    {
        $message = $conversation->messages()->findOrFail($messageId);

        return DB::transaction(fn () => Report::query()->firstOrCreate([
            'reporter_id' => $actor->id,
            'reportable_type' => $message->getMorphClass(),
            'reportable_id' => $message->id,
            'reason' => $reason,
        ], ['details' => $details]), attempts: 5);
    }
}
