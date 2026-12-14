<?php

namespace App\Http\Resources\Messaging;

use App\Http\Resources\Support\UnwrappedResource;
use App\Models\Messaging\Message;
use App\Models\Messaging\MessageAttachment;
use Illuminate\Http\Request;

/** @mixin Message */
final class MessageResource extends UnwrappedResource
{
    public function __construct(
        mixed $resource,
        private readonly bool $showOwnNonce = false,
        private readonly ?int $companyId = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $audience = $actor->isEmployer() ? 'employer' : 'candidate';
        $query = $actor->isEmployer() && $this->companyId !== null ? ['company_id' => $this->companyId] : [];

        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender_id' => $this->sender_id,
            'content' => $this->content,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
            'sender' => $this->whenLoaded('sender', fn () => $this->sender->only(['id', 'name'])),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn (MessageAttachment $item) => [
                'id' => $item->id, 'name' => $item->name, 'mime' => $item->mime, 'size_bytes' => $item->size_bytes,
                ...($item->supportsInlinePreview() ? ['preview_url' => route("audience.{$audience}.messages.attachments.preview", [
                    'conversation' => $this->conversation_id, 'attachment' => $item->id, ...$query,
                ], false)] : []),
                'download_url' => route("audience.{$audience}.messages.attachments.download", [
                    'conversation' => $this->conversation_id, 'attachment' => $item->id, ...$query,
                ], false),
            ])->all(), []),
            'client_nonce' => $this->when($this->showOwnNonce && (int) $this->sender_id === (int) $actor->id, $this->client_nonce),
        ];
    }
}
