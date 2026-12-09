<?php

namespace App\Http\Resources\Moderation\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReviewedMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sender_id' => $this->sender_id,
            'content' => $this->content,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
