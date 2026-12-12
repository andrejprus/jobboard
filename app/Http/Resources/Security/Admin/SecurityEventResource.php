<?php

namespace App\Http\Resources\Security\Admin;

use App\Models\Security\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SecurityEvent */
final class SecurityEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'user_id' => $this->user_id,
            'ip' => $this->ip,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
