<?php

namespace App\Http\Resources\Applications\Admin;

use App\Models\Applications\Application;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Application */
final class ApplicationAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new ApplicationAdminResource($this->resource))->resolve($request),
            'updated_at' => ApiDate::iso($this->updated_at),
            'withdrawn_at' => ApiDate::iso($this->withdrawn_at),
            'status_history' => $this->whenLoaded('admin_status_history', fn ($history) => $history->map(
                static fn (object $transition) => [
                    'id' => (int) $transition->id,
                    'status' => $transition->public_status,
                    'created_at' => ApiDate::iso($transition->created_at),
                ],
            ), []),
        ];
    }
}
