<?php

namespace App\Data\Messaging;

use App\Models\Messaging\Message;

final readonly class MessageDelivery
{
    public function __construct(public Message $message, public bool $created) {}
}
