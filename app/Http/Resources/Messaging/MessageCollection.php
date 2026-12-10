<?php

namespace App\Http\Resources\Messaging;

use App\Models\Messaging\Message;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

final class MessageCollection extends ResourceCollection
{
    public static $wrap = null;

    public function __construct(Collection $messages, ?int $companyId, bool $showOwnNonce = false)
    {
        parent::__construct($messages->map(fn (Message $message) => new MessageResource($message, $showOwnNonce, $companyId)));
    }
}
