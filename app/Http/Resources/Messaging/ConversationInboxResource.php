<?php

namespace App\Http\Resources\Messaging;

use App\Models\Messaging\Conversation;
use Illuminate\Http\Request;

final class ConversationInboxResource extends ConversationResource
{
    public function __construct(Conversation $thread, private readonly array $contact, private readonly ?int $companyId)
    {
        parent::__construct($thread);
    }

    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'contact' => [
                'id' => $this->contact['id'],
                'name' => $this->contact['name'],
                'avatar_url' => $this->contact['avatar_url'],
            ],
            'unread_count' => $this->whenCounted('unread'),
            'messages' => $this->whenLoaded('messages', fn ($messages) => new MessageCollection($messages, $this->companyId), []),
        ];
    }
}
