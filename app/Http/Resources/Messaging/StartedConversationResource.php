<?php

namespace App\Http\Resources\Messaging;

use App\Data\Messaging\StartedConversation;
use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class StartedConversationResource extends UnwrappedResource
{
    public function __construct(StartedConversation $started, private readonly ?int $companyId)
    {
        parent::__construct($started);
    }

    public function toArray(Request $request): array
    {
        return [
            'conversation' => new ConversationResource($this->resource->conversation),
            'message' => new MessageResource($this->resource->delivery->message, companyId: $this->companyId),
        ];
    }
}
