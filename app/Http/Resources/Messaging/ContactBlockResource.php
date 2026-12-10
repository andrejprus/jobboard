<?php

namespace App\Http\Resources\Messaging;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ContactBlockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'blocked_by_me' => $this->resource['blocked_by_me'],
            'sending_allowed' => $this->resource['sending_allowed'],
        ];
    }
}
