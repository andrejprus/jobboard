<?php

namespace App\Http\Resources\Messaging;

use App\Models\Messaging\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ConversationResource extends JsonResource
{
    private ?array $inboxContact = null;

    public function __construct(mixed $resource, private readonly ?int $companyId = null)
    {
        parent::__construct($resource);
    }

    public function withInboxContact(array $contact): self
    {
        $this->inboxContact = $contact;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $summary = [
            ...$this->resource->only(['id', 'employer_id', 'seeker_id', 'company_id', 'job_listing_id', 'created_at', 'updated_at']),
            'employer' => $this->employer->only(['id', 'name']),
            'seeker' => $this->seeker->only(['id', 'name']),
            'job_listing' => $this->jobListing?->only(['id', 'title', 'slug']),
        ];

        return $this->inboxContact === null ? $summary : [
            ...$summary,
            'contact' => $this->inboxContact,
            'unread_count' => $this->unread_count,
            'messages' => $this->messages->map(fn (Message $item) => (new MessageResource($item, companyId: $this->companyId))->resolve($request))->all(),
        ];
    }
}
