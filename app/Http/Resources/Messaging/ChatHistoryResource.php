<?php

namespace App\Http\Resources\Messaging;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class ChatHistoryResource extends UnwrappedResource
{
    public function __construct(
        Collection $messages,
        private readonly array $meta,
        private readonly array $context,
        private readonly ?int $companyId,
    ) {
        parent::__construct($messages);
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => new MessageCollection($this->resource, $this->companyId, showOwnNonce: true),
            'meta' => Arr::only($this->meta, ['older_before', 'has_more_after', 'next_after', 'unread_count', 'first_unread_id']),
            'context' => Arr::only($this->context, ['blocked_by_me', 'sending_allowed', 'contact', 'company', 'job', 'candidate', 'application']),
        ];
    }
}
