<?php

namespace App\Http\Resources\Audit\Admin;

use App\Models\Audit\AuditLog;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
final class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'actor' => $this->whenLoaded('actor', fn ($actor) => AvatarUrls::identity($actor)),
            'action' => $this->action,
            'subject_type' => $this->subject_type === null ? null : class_basename($this->subject_type),
            'subject_id' => $this->subject_id,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
