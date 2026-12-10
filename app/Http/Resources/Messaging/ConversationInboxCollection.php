<?php

namespace App\Http\Resources\Messaging;

use App\Models\Messaging\Conversation;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

final class ConversationInboxCollection extends ResourceCollection
{
    public static $wrap = null;

    public function __construct(Collection $threads, array $contacts, ?int $companyId)
    {
        parent::__construct($threads->map(fn (Conversation $thread) => new ConversationInboxResource($thread, $contacts[$thread->id], $companyId)));
    }
}
