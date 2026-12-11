<?php

namespace App\Queries\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\MessageAttachment;
use Illuminate\Support\Facades\Storage;

final class ConversationAttachment
{
    public function find(Conversation $conversation, int $attachment): MessageAttachment
    {
        $file = MessageAttachment::query()->whereIn('message_id', $conversation->messages()->select('id'))
            ->findOrFail($attachment);

        abort_unless(preg_match('~^chat-attachments/[a-f0-9-]{36}\.(?:pdf|docx|xlsx|csv|txt|jpg|png|webp)$~D', $file->storage_path)
            && Storage::disk('local')->exists($file->storage_path), 404);

        return $file;
    }
}
