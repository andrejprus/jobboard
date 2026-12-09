<?php

namespace App\Data\Messaging;

use App\Models\Messaging\Conversation;

final readonly class StartedConversation
{
    public function __construct(public Conversation $conversation, public MessageDelivery $delivery) {}
}
