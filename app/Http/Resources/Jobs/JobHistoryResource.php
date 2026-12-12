<?php

namespace App\Http\Resources\Jobs;

use App\Models\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
final class JobHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'action' => $this->action,
            'meta' => $this->meta,
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
