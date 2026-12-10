<?php

namespace Database\Factories\Messaging;

use App\Models\Messaging\Message;
use App\Models\Messaging\MessageAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MessageAttachment>
 */
class MessageAttachmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory(),
            'name' => 'attachment.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 1024,
            'position' => 0,
            'storage_path' => 'chat-attachments/'.Str::uuid().'.pdf',
        ];
    }
}
